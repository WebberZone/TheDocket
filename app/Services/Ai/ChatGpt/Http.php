<?php

namespace App\Services\Ai\ChatGpt;

/**
 * Sends one request to OpenAI. It must not follow redirects.
 *
 * @since 0.23.0
 */
interface Http
{
    /**
     * @param  array<string, string>  $headers
     * @return array{status: int, body: string}
     *
     * @throws ChatGptException when there is no answer
     */
    public function send(string $method, string $url, #[\SensitiveParameter] array $headers = [], #[\SensitiveParameter] ?string $body = null, string $contentType = 'application/json', string $accept = 'application/json'): array;
}
