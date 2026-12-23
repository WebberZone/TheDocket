<?php

namespace App\Services\Ai;

use App\Exceptions\FetchFailedException;
use App\Services\Ai\ChatGpt\ChatGptException;
use App\Services\Ai\ChatGpt\Http;
use App\Services\Ai\ChatGpt\Lock;
use App\Services\Ai\ChatGpt\Store;
use App\Services\EncryptedSetting;
use App\Services\Fetching\SafeHttpClient;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * What Docket gives the ChatGPT sign-in: its HTTP client, encrypted settings
 * and a lock.
 *
 * @since 0.23.0
 */
class ChatGptBridge implements Http, Lock, Store
{
    public function __construct(private readonly SafeHttpClient $client, private readonly EncryptedSetting $secrets) {}

    public function send(string $method, string $url, #[\SensitiveParameter] array $headers = [], #[\SensitiveParameter] ?string $body = null, string $contentType = 'application/json', string $accept = 'application/json'): array
    {
        try {
            $response = $this->client->api($method, $url, $headers, $body, $contentType, $accept, timeout: (int) config('docket.ai.timeout'));
        } catch (FetchFailedException) {
            throw ChatGptException::unavailable();
        }

        return ['status' => $response->status, 'body' => $response->body];
    }

    public function read(string $name): ?array
    {
        $value = $this->secrets->get('ai.chatgpt.'.$name);
        $value = $value === null ? null : json_decode($value, true);

        return is_array($value) ? $value : null;
    }

    public function write(string $name, #[\SensitiveParameter] ?array $value): void
    {
        $this->secrets->set('ai.chatgpt.'.$name, $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR));
    }

    // Held for longer than a refresh with its timeout can take.
    public function run(Closure $work): mixed
    {
        try {
            return Cache::lock('docket:chatgpt', 4 * (int) config('docket.ai.timeout'))->block((int) config('docket.ai.timeout'), $work);
        } catch (LockTimeoutException) {
            throw ChatGptException::unavailable();
        }
    }
}
