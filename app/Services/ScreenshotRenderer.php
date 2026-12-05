<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ScreenshotRenderer
{
    public const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    public function configured(): bool
    {
        return $this->baseUrl() !== null && preg_match('/^[A-Za-z0-9_-]{32,128}$/', (string) config('docket.screenshots.api_token')) === 1;
    }

    public function capture(string $url): string
    {
        $baseUrl = $this->baseUrl();
        $token = (string) config('docket.screenshots.api_token');

        if ($baseUrl === null || preg_match('/^[A-Za-z0-9_-]{32,128}$/', $token) !== 1) {
            throw new RuntimeException('The screenshot renderer is not configured.');
        }

        $request = $this->request($token);
        $submitted = $request->post($baseUrl.'/v1/captures', ['url' => $url]);

        if ($submitted->status() !== 202 || ! is_string($jobId = $submitted->json('id')) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $jobId) !== 1) {
            throw new RuntimeException('The screenshot renderer could not accept the capture.');
        }

        $deadline = microtime(true) + max(5, (int) config('docket.screenshots.timeout', 40));
        do {
            usleep(500_000);
            $status = $request->get($baseUrl.'/v1/captures/'.$jobId);

            if ($status->status() === 200 && $status->json('status') === 'complete') {
                $image = $this->request($token, 15)->withOptions(['stream' => true])->get($baseUrl.'/v1/captures/'.$jobId.'/image');

                if ($image->status() !== 200 || $image->header('Content-Type') !== 'image/jpeg') {
                    throw new RuntimeException('The screenshot renderer returned an invalid image.');
                }

                $contentLength = $image->header('Content-Length');
                if (ctype_digit($contentLength) && (int) $contentLength > self::MAX_IMAGE_BYTES) {
                    throw new RuntimeException('The screenshot renderer returned an oversized image.');
                }

                $stream = $image->toPsrResponse()->getBody();
                $bytes = '';
                while (! $stream->eof()) {
                    $chunk = $stream->read(8192);
                    if ($chunk === '') {
                        throw new RuntimeException('The screenshot renderer returned an incomplete image.');
                    }
                    $bytes .= $chunk;
                    if (strlen($bytes) > self::MAX_IMAGE_BYTES) {
                        throw new RuntimeException('The screenshot renderer returned an oversized image.');
                    }
                }

                if (strlen($bytes) < 4
                    || ! str_starts_with($bytes, "\xFF\xD8\xFF")
                    || ! str_ends_with($bytes, "\xFF\xD9")
                    || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'image/jpeg') {
                    throw new RuntimeException('The screenshot renderer returned an invalid image.');
                }

                return $bytes;
            }

            if ($status->status() === 200 && $status->json('status') === 'failed') {
                throw new RuntimeException('The screenshot renderer could not capture this page.');
            }

            if ($status->status() !== 200 || ! in_array($status->json('status'), ['queued', 'pending', 'active'], true)) {
                throw new RuntimeException('The screenshot renderer returned an unexpected response.');
            }
        } while (microtime(true) < $deadline);

        throw new RuntimeException('The screenshot renderer took too long to capture this page.');
    }

    protected function request(string $token, int $timeout = 4): PendingRequest
    {
        return Http::acceptJson()
            ->withToken($token)
            ->connectTimeout(3)
            ->timeout($timeout)
            ->withOptions(['allow_redirects' => false, 'proxy' => []]);
    }

    protected function baseUrl(): ?string
    {
        $configured = rtrim(trim((string) config('docket.screenshots.renderer_url')), '/');
        if ($configured === '') {
            return null;
        }

        $parts = parse_url($configured);
        if (! is_array($parts)
            || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            return null;
        }

        if ($parts['scheme'] === 'http') {
            $host = trim((string) $parts['host'], '[]');
            $isLoopback = $host === 'localhost';
            if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
                $isLoopback = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
                    && (str_starts_with($host, '127.') || $host === '::1');
            }
            if (! $isLoopback) {
                return null;
            }
        }

        return $configured;
    }
}
