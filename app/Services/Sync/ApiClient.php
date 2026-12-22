<?php

namespace App\Services\Sync;

use App\Exceptions\FetchFailedException;
use App\Services\Fetching\SafeHttpClient;

/**
 * JSON requests to an outside service, without following redirects.
 *
 * @since 0.22.0
 */
class ApiClient
{
    public function __construct(private readonly SafeHttpClient $http) {}

    /**
     * @since 0.22.0
     *
     * @param  array<string, string>  $headers
     * @param  ?array<string, mixed>  $body
     * @return array<mixed>
     *
     * @throws SyncException
     */
    public function send(string $service, string $method, string $url, #[\SensitiveParameter] array $headers, ?array $body = null): array
    {
        try {
            $response = $this->http->api($method, $url, $headers, $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), maxBytes: 5 * 1024 * 1024, timeout: 30);
        } catch (FetchFailedException) {
            throw new SyncException("{$service} could not be reached.");
        }

        if ($response->status < 200 || $response->status >= 300) {
            throw new SyncException(match ($response->status) {
                401, 403 => "{$service} rejected the token, or it may not write there.",
                404 => "{$service} could not find the page. Check that it is shared with your integration.",
                429 => "{$service} asked for fewer requests. The rest will be sent next time.",
                default => "{$service} returned HTTP {$response->status}.",
            }, $response->status);
        }

        $data = json_decode($response->body, true);

        return is_array($data) ? $data : [];
    }
}
