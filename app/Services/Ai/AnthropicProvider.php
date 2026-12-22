<?php

namespace App\Services\Ai;

use App\Exceptions\FetchFailedException;
use App\Services\Fetching\SafeHttpClient;
use Illuminate\Support\Facades\Log;

/**
 * The Anthropic Messages API.
 *
 * @since 0.22.0
 */
class AnthropicProvider implements AiProvider
{
    private const URL = 'https://api.anthropic.com/v1/messages';

    private const VERSION = '2026-10-21';

    /** Models that take an effort level and a server-side fallback. */
    private const WITH_EFFORT = ['claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5'];

    public function __construct(private readonly SafeHttpClient $http, private readonly AiSettings $settings) {}

    /**
     * @since 0.22.0
     */
    public function complete(string $instructions, string $input, ?array $schema = null): string
    {
        $key = $this->settings->apiKey();

        if ($key === null) {
            throw new AiException('Add your API key under Settings, AI.');
        }

        $model = $this->settings->model();
        $headers = ['x-api-key' => $key, 'anthropic-version' => self::VERSION];
        $body = [
            'model' => $model,
            'max_tokens' => (int) config('docket.ai.max_output_tokens'),
            'system' => $instructions,
            'messages' => [['role' => 'user', 'content' => $input]],
        ];
        $output = $schema === null ? [] : ['format' => ['type' => 'json_schema', 'schema' => $schema]];

        if (in_array($model, self::WITH_EFFORT, true)) {
            $output['effort'] = 'low';
            // A declined request is retried on a model Anthropic picks.
            $body['fallbacks'] = 'default';
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
        }

        if ($output !== []) {
            $body['output_config'] = $output;
        }

        try {
            $response = $this->http->post(self::URL, json_encode($body, JSON_THROW_ON_ERROR), $headers, 1024 * 1024, (int) config('docket.ai.timeout'));
        } catch (FetchFailedException $e) {
            throw new AiException('The AI service could not be reached. Try again later.', 0, $e);
        }

        if ($response->status !== 200) {
            // The status only: an error body can quote the request.
            Log::warning('The AI service refused a request.', ['status' => $response->status]);

            throw new AiException(match (true) {
                $response->status === 401, $response->status === 403 => 'The AI service rejected the API key.',
                $response->status === 429, $response->status >= 500 => 'The AI service is busy. Try again later.',
                default => "The AI service could not do that (HTTP {$response->status}). Check the model name.",
            });
        }

        $data = json_decode($response->body, true);
        $stop = is_array($data) ? ($data['stop_reason'] ?? null) : null;

        if ($stop === 'refusal') {
            throw new AiException('The AI service declined to work on this article.');
        }

        $text = '';

        foreach (is_array($data) && is_array($data['content'] ?? null) ? $data['content'] : [] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }

        if ($stop === 'max_tokens' || trim($text) === '') {
            throw new AiException('The AI service did not give a complete answer.');
        }

        return trim($text);
    }
}
