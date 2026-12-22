<?php

namespace App\Services\Ai;

/**
 * The services the owner can choose, each with its fixed official address.
 *
 * @since 0.22.0
 */
enum Provider: string
{
    case Anthropic = 'anthropic';
    case OpenAi = 'openai';
    case OpenRouter = 'openrouter';
    case Xai = 'xai';

    /**
     * @since 0.22.0
     */
    public function label(): string
    {
        return match ($this) {
            self::Anthropic => 'Anthropic',
            self::OpenAi => 'OpenAI',
            self::OpenRouter => 'OpenRouter',
            self::Xai => 'xAI (Grok)',
        };
    }

    /**
     * Passed to the package explicitly, so no environment variable can
     * redirect an article or a key.
     *
     * @since 0.22.0
     */
    public function url(): string
    {
        return match ($this) {
            self::Anthropic => 'https://api.anthropic.com/v1',
            self::OpenAi => 'https://api.openai.com/v1',
            self::OpenRouter => 'https://openrouter.ai/api/v1',
            self::Xai => 'https://api.x.ai/v1',
        };
    }

    /**
     * Blank when the owner has to name the model.
     *
     * @since 0.22.0
     */
    public function defaultModel(): string
    {
        return (string) config('docket.ai.models.'.$this->value);
    }
}
