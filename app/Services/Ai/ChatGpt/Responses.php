<?php

namespace App\Services\Ai\ChatGpt;

/**
 * The model list and the Responses API with a ChatGPT plan's token. Only a
 * streamed, unstored request is allowed, and everything that comes back is
 * untrusted.
 *
 * @since 0.23.0
 */
class Responses
{
    private const BASE = 'https://api.openai.com/v1';

    public function __construct(private readonly Http $http, private readonly Account $account) {}

    /**
     * @since 0.23.0
     *
     * @return list<array{0: mixed, 1: mixed}> each listed model's ID and name
     *
     * @throws ChatGptException
     */
    public function models(): array
    {
        $body = json_decode($this->send('GET', '/models')['body'], true);
        $models = [];

        foreach ((array) ($body['models'] ?? $body['data'] ?? []) as $model) {
            if (($model['visibility'] ?? 'list') === 'list' && ($model['supported_in_api'] ?? true) !== false) {
                $models[] = [$model['slug'] ?? $model['id'] ?? null, $model['display_name'] ?? null];
            }
        }

        return $models;
    }

    /**
     * @since 0.23.0
     *
     * @param  array<string, mixed>|null  $schema  a JSON schema the answer must follow
     * @return array{text: string, stopped: 'declined'|'incomplete'|null}
     *
     * @throws ChatGptException
     */
    public function create(string $model, string $instructions, string $input, ?array $schema = null): array
    {
        $request = [
            'model' => $model,
            'instructions' => $instructions,
            'input' => [['role' => 'user', 'content' => [['type' => 'input_text', 'text' => $input]]]],
            'store' => false,
            'stream' => true,
        ] + ($schema === null ? [] : ['text' => ['format' => ['type' => 'json_schema', 'name' => 'answer', 'schema' => $schema, 'strict' => true]]]);

        return $this->read($this->send('POST', '/responses', json_encode($request, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), 'text/event-stream')['body']);
    }

    /**
     * A refused token is refreshed and the request tried once more.
     *
     * @return array{status: int, body: string}
     */
    private function send(string $method, string $path, ?string $body = null, string $accept = 'application/json'): array
    {
        $token = $this->account->accessToken();
        $response = $this->http->send($method, self::BASE.$path, ['Authorization' => 'Bearer '.$token], $body, accept: $accept);

        if ($response['status'] === 401) {
            $token = $this->account->accessToken($token);
            $response = $this->http->send($method, self::BASE.$path, ['Authorization' => 'Bearer '.$token], $body, accept: $accept);
        }

        if ($response['status'] !== 200) {
            $error = json_decode($response['body'], true)['error'] ?? null;

            throw $this->failure(is_array($error) ? ($error['code'] ?? null) : null, $response['status']);
        }

        return $response;
    }

    private function failure(mixed $code, int $status): ChatGptException
    {
        return match (true) {
            $code === 'subscription_sharing_usage_limit_exceeded', $status === 429 => ChatGptException::limit(),
            $status === 401 => ChatGptException::expired(),
            $status === 403 => ChatGptException::refused(),
            $status >= 500 => ChatGptException::unavailable(),
            default => new ChatGptException('OpenAI could not do that. Choose another model.'),
        };
    }

    /**
     * Only a stream that ends with response.completed is an answer.
     *
     * @return array{text: string, stopped: 'declined'|'incomplete'|null}
     */
    private function read(string $stream): array
    {
        $items = [];
        $final = null;

        foreach (preg_split('/\r?\n\r?\n/', $stream) ?: [] as $block) {
            preg_match_all('/^data: ?(.*)$/m', $block, $lines);
            $event = json_decode(rtrim(implode("\n", $lines[1]), "\r"), true);

            if (! is_array($event)) {
                continue;
            }

            match ($event['type'] ?? null) {
                'response.output_item.done' => $items[] = $event['item'] ?? [],
                'response.completed' => $final = (array) ($event['response'] ?? []),
                'response.incomplete' => $final = ['status' => 'incomplete'],
                'response.failed' => throw $this->failure($event['response']['error']['code'] ?? null, 200),
                'error' => throw $this->failure($event['code'] ?? $event['error']['code'] ?? null, 200),
                default => null,
            };
        }

        if ($final === null) {
            throw new ChatGptException('OpenAI did not give a complete answer.');
        }

        $text = '';
        $stopped = ($final['status'] ?? null) === 'incomplete' ? 'incomplete' : null;

        foreach (($final['output'] ?? []) ?: $items as $item) {
            foreach ((array) ($item['content'] ?? []) as $part) {
                if (($part['type'] ?? null) === 'refusal') {
                    $stopped = 'declined';
                } elseif (($part['type'] ?? null) === 'output_text' && is_string($part['text'] ?? null)) {
                    $text .= $part['text'];
                }
            }
        }

        return ['text' => $text, 'stopped' => $stopped];
    }
}
