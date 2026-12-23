<?php

namespace App\Services\Ai;

/**
 * Grok, through xAI's API.
 *
 * @since 0.23.0
 */
class Xai extends KeyProvider
{
    public function id(): string
    {
        return 'xai';
    }

    public function name(): string
    {
        return 'xAI (Grok)';
    }

    public function description(): string
    {
        return 'Use Grok with your own API key.';
    }

    protected function url(): string
    {
        return 'https://api.x.ai/v1';
    }
}
