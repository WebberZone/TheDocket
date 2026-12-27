<?php

namespace App\Services\Fetching;

use App\Exceptions\FetchFailedException;
use App\Exceptions\ResponseTooLargeException;
use App\Exceptions\UnsafeUrlException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The only way Docket fetches anything from the internet. Saved links are
 * attacker-controlled input (a shared link, an imported CSV, a bookmarklet
 * click on a hostile page), so every request is treated as a possible
 * server-side request forgery:
 *
 *  - only http and https;
 *  - the host is resolved here and every address it resolves to must be
 *    public (see IpGuard), then the connection is pinned to the vetted
 *    address with CURLOPT_RESOLVE so a second DNS answer cannot swap in
 *    127.0.0.1 between the check and the connect (DNS rebinding);
 *  - redirects are followed by hand, and each hop is vetted the same way;
 *  - connect and total timeouts, a redirect cap, and a byte cap enforced
 *    twice: a progress callback aborts the transfer as soon as the wire
 *    bytes pass the cap, and the body is written into a capped sink so the
 *    decompressed size is bounded too (a gzip bomb is stopped while it
 *    inflates, not after Guzzle has buffered it).
 *
 * The transport is always Guzzle's cURL handler. Address pinning is a
 * cURL option, and Guzzle's default handler stack sends some requests
 * through its PHP-stream handler instead, which refuses (Guzzle 8) or
 * silently ignores (Guzzle 7) cURL options. Http::fake() still works: the
 * fake sits in front of whichever handler is set.
 *
 * If the host routes outbound traffic through an HTTP proxy (HTTPS_PROXY
 * and friends), the proxy does its own DNS lookup and the pinning above
 * cannot apply; the address checks still run.
 */
class SafeHttpClient
{
    public function __construct(
        protected HostResolver $resolver,
        protected IpGuard $guard,
    ) {}

    /**
     * GET a URL and return its body, refusing anything unsafe.
     *
     * @param  int  $maxBytes  abandon the download past this many bytes
     * @param  string  $accept  the Accept header to send
     * @param  int|null  $timeout  seconds per request; the fetch.timeout setting when null
     * @param  array<string, string>  $headers  extra request headers, such as cache validators
     *
     * @throws FetchFailedException
     */
    public function get(string $url, int $maxBytes, string $accept = '*/*', ?int $timeout = null, array $headers = [], bool $httpsOnly = false): FetchedResponse
    {
        $maxRedirects = (int) config('docket.fetch.max_redirects', 5);
        $deadline = $timeout !== null && config('docket.hosted') ? microtime(true) + max(1, $timeout) : null;

        for ($hop = 0; ; $hop++) {
            if ($httpsOnly) {
                $parts = parse_url($url);
                if (($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
                    throw new UnsafeUrlException('This request requires HTTPS without URL credentials on every hop.');
                }
            }
            [$host, $port, $address] = $this->vet($url);

            $seconds = $timeout ?? (int) settings('fetch.timeout');

            if ($deadline !== null) {
                $remaining = $deadline - microtime(true);
                if ($remaining <= 0) {
                    throw new FetchFailedException('The download timed out.');
                }

                $seconds = min($seconds, (int) ceil($remaining));
            }

            $response = $this->send($url, $host, $port, $address, $accept, $maxBytes, $seconds, $headers);
            $status = $response->status();
            $location = $response->header('Location');

            if ($status >= 300 && $status < 400 && $location !== '') {
                if ($hop >= $maxRedirects) {
                    throw FetchFailedException::permanent("Gave up after more than {$maxRedirects} redirects.");
                }

                $url = (string) UriResolver::resolve(Utils::uriFor($url), Utils::uriFor($location));

                continue;
            }

            if ($status >= 400) {
                throw new FetchFailedException(
                    "The site responded with HTTP {$status}.",
                    permanent: $status !== 408 && $status !== 429 && $status < 500,
                );
            }

            [$contentType, $charset] = $this->parseContentType($response->header('Content-Type'));

            $length = $response->header('Content-Length');
            if (is_numeric($length) && (int) $length > $maxBytes) {
                throw new ResponseTooLargeException($this->tooLargeMessage($maxBytes), $maxBytes);
            }

            return new FetchedResponse(
                url: $url,
                status: $status,
                contentType: $contentType,
                charset: $charset,
                body: $this->body($response, $maxBytes),
                etag: $response->header('ETag') ?: null,
                lastModified: $response->header('Last-Modified') ?: null,
            );
        }
    }

    /**
     * The status a URL ends on, error statuses included, vetted and followed
     * like get().
     *
     * @since 0.22.0
     *
     * @param  'HEAD'|'GET'  $method
     * @param  int  $maxBytes  abandon a GET's download past this many bytes
     *
     * @throws FetchFailedException when there is no answer to report
     */
    public function status(string $url, string $method, int $maxBytes, int $timeout): int
    {
        $maxRedirects = (int) config('docket.fetch.max_redirects', 5);

        for ($hop = 0; ; $hop++) {
            [$host, $port, $address] = $this->vet($url);

            $response = $this->send($url, $host, $port, $address, 'text/html,*/*;q=0.5', $maxBytes, $timeout, [], $method);
            $status = $response->status();
            $location = $response->header('Location');

            if ($status < 300 || $status >= 400 || $location === '') {
                return $status;
            }

            if ($hop >= $maxRedirects) {
                throw FetchFailedException::permanent("Gave up after more than {$maxRedirects} redirects.");
            }

            $url = (string) UriResolver::resolve(Utils::uriFor($url), Utils::uriFor($location));
        }
    }

    /**
     * Send a body to an API, vetted like get(). Redirects are not followed,
     * and error statuses are returned for the caller to explain.
     *
     * @since 0.22.0
     *
     * @param  array<string, string>  $headers  which may hold credentials
     *
     * @throws FetchFailedException
     */
    public function post(string $url, string $body, #[\SensitiveParameter] array $headers, int $maxBytes, int $timeout, string $method = 'POST'): FetchedResponse
    {
        return $this->api($method, $url, $headers, $body, maxBytes: $maxBytes, timeout: $timeout);
    }

    /**
     * One request to an API, with or without a body, vetted like get().
     * A redirect is never followed, so credentials go nowhere else; its
     * status, like an error status, is returned for the caller to refuse.
     *
     * @since 0.23.0
     *
     * @param  array<string, string>  $headers  which may hold credentials
     * @param  ?string  $body  already encoded as $contentType
     *
     * @throws FetchFailedException
     */
    public function api(string $method, string $url, #[\SensitiveParameter] array $headers = [], #[\SensitiveParameter] ?string $body = null, string $contentType = 'application/json', string $accept = 'application/json', int $maxBytes = 5242880, int $timeout = 30): FetchedResponse
    {
        [$host, $port, $address] = $this->vet($url);
        $response = $this->send($url, $host, $port, $address, $accept, $maxBytes, $timeout, $headers, $method, $body, $contentType);
        [$type, $charset] = $this->parseContentType($response->header('Content-Type'));

        return new FetchedResponse(url: $url, status: $response->status(), contentType: $type, charset: $charset, body: $this->body($response, $maxBytes));
    }

    /**
     * Check the URL's scheme and that every address its host resolves to
     * is public. Returns the host, port and the vetted address to pin.
     *
     * @return array{0: string, 1: int, 2: string}
     *
     * @throws FetchFailedException
     */
    public function vet(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new UnsafeUrlException('Only http and https links can be fetched.');
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        $addresses = $this->resolver->resolve($host);

        if ($addresses === []) {
            throw new FetchFailedException("Could not find the server for {$host}.");
        }

        foreach ($addresses as $address) {
            if (! $this->guard->allows($address)) {
                throw new UnsafeUrlException("Refused to fetch {$host}: it points at a private or local network address.");
            }
        }

        return [trim($host, '[]'), $port, $addresses[0]];
    }

    /**
     * @param  array<string, string>  $headers
     *
     * @throws FetchFailedException
     */
    protected function send(string $url, string $host, int $port, string $address, string $accept, int $maxBytes, int $timeout, #[\SensitiveParameter] array $headers = [], string $method = 'GET', #[\SensitiveParameter] ?string $body = null, string $contentType = 'application/json'): Response
    {
        $pinned = str_contains($address, ':') ? "[{$address}]" : $address;

        // An IP-literal URL has nothing to resolve, so nothing to pin.
        $curl = [];

        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            $curl[CURLOPT_RESOLVE] = ["{$host}:{$port}:{$pinned}"];
        }

        $tooLarge = false;
        // cURL decompresses before it writes, so this sink counts the
        // bytes that would live in memory; the progress callback above
        // caps the wire bytes for transports where it reports.
        $sink = new CappedBodyStream($maxBytes, function () use (&$tooLarge): void {
            $tooLarge = true;
        });

        try {
            $request = Http::withHeaders([
                'User-Agent' => (string) config('docket.fetch.user_agent'),
                'Accept' => $accept,
                'Accept-Language' => 'en-GB,en;q=0.9,*;q=0.5',
            ] + $headers)
                ->setHandler(new CurlHandler())
                ->timeout(max(1, $timeout))
                ->connectTimeout((int) config('docket.fetch.connect_timeout', 10))
                ->withoutRedirecting()
                ->withOptions([
                    'protocols' => ['http', 'https'],
                    'proxy' => '',
                    'curl' => $curl,
                    'sink' => $sink,
                    // Returning true aborts the transfer. The expected size
                    // is known as soon as the headers arrive, so an
                    // oversized Content-Length stops before the body.
                    'progress' => function (int $expected, int $downloaded) use ($maxBytes, $method, &$tooLarge): bool {
                        // A HEAD declares a length but sends nothing.
                        // Kept once set: the sink may already have refused the body.
                        return $tooLarge = $tooLarge || ($method !== 'HEAD' && $expected > $maxBytes) || $downloaded > $maxBytes;
                    },
                ]);

            return ($body === null ? $request : $request->withBody($body, $contentType))->send($method, $url);
        } catch (ConnectionException|TransferException $e) {
            if ($tooLarge) {
                throw new ResponseTooLargeException($this->tooLargeMessage($maxBytes), $maxBytes);
            }

            throw new FetchFailedException('Could not connect: '.$this->shortError($e->getMessage()));
        }
    }

    /**
     * The body, with the cap checked again for transports that don't report
     * progress (Http::fake() in tests).
     *
     * @throws FetchFailedException
     */
    protected function body(Response $response, int $maxBytes): string
    {
        $body = $response->body();

        if (strlen($body) > $maxBytes) {
            throw new ResponseTooLargeException($this->tooLargeMessage($maxBytes), $maxBytes);
        }

        return $body;
    }

    /**
     * @return array{0: string, 1: string|null} the bare MIME type and charset
     */
    protected function parseContentType(string $header): array
    {
        $parts = array_map('trim', explode(';', strtolower($header)));
        $charset = null;

        foreach (array_slice($parts, 1) as $parameter) {
            if (str_starts_with($parameter, 'charset=')) {
                $charset = trim(substr($parameter, 8), "\"' ");
            }
        }

        return [$parts[0], $charset ?: null];
    }

    protected function tooLargeMessage(int $maxBytes): string
    {
        return 'The page is larger than the '.number_format($maxBytes / 1024).' KB limit.';
    }

    protected function shortError(string $message): string
    {
        // cURL errors carry the whole URL and a docs link; the first
        // sentence is the useful part.
        $message = (string) preg_replace('/\s*\(see https?:\/\/[^)]+\)/', '', $message);

        return mb_strimwidth(trim($message), 0, 200, '…');
    }
}
