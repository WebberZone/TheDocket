<?php

namespace App\Services\Ai;

/**
 * Claude, through Anthropic's API.
 *
 * @since 0.23.0
 */
class Anthropic extends KeyProvider
{
    public function id(): string
    {
        return 'anthropic';
    }

    public function name(): string
    {
        return 'Anthropic';
    }

    public function description(): string
    {
        return 'Use Claude with your own API key.';
    }

    protected function url(): string
    {
        return 'https://api.anthropic.com/v1';
    }

    protected function headers(#[\SensitiveParameter] string $key): array
    {
        return ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'];
    }

    protected function fetchModels(): iterable
    {
        $after = '';

        // A few pages at most.
        for ($page = 0; $page < 5; $page++) {
            $reply = $this->get($this->url().'/models?limit=1000'.$after, (string) $this->value('key'));

            foreach ((array) ($reply['data'] ?? []) as $model) {
                yield [$model['id'] ?? null, $model['display_name'] ?? null];
            }

            if (($reply['has_more'] ?? false) !== true || ! is_string($reply['last_id'] ?? null)) {
                return;
            }

            $after = '&after_id='.rawurlencode($reply['last_id']);
        }
    }
}
