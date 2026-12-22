<?php

namespace App\Services\Ai;

/**
 * GPT models, through OpenAI's API.
 *
 * @since 0.23.0
 */
class OpenAi extends KeyProvider
{
    public function id(): string
    {
        return 'openai';
    }

    public function name(): string
    {
        return 'OpenAI';
    }

    public function description(): string
    {
        return 'Use GPT with your own API key.';
    }

    protected function url(): string
    {
        return 'https://api.openai.com/v1';
    }
}
