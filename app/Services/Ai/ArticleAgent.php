<?php

namespace App\Services\Ai;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;

/**
 * One question about one article. Nothing is remembered.
 *
 * @since 0.22.0
 */
class ArticleAgent implements Agent, HasProviderOptions
{
    use Promptable;

    /** Anthropic models that take an effort level. */
    private const WITH_EFFORT = ['claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5', 'claude-haiku-5-5'];

    public function __construct(private readonly string $task, private readonly string $model) {}

    /**
     * @since 0.22.0
     */
    public function instructions(): string
    {
        return $this->task;
    }

    /**
     * @since 0.22.0
     */
    public function maxTokens(): int
    {
        return (int) config('docket.ai.max_output_tokens');
    }

    /**
     * @since 0.22.0
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        return match (true) {
            // Asks xAI not to store the request.
            $provider === Lab::xAI => ['store' => false],
            $provider === Lab::Anthropic && in_array($this->model, self::WITH_EFFORT, true) => ['output_config' => ['effort' => 'low']],
            default => [],
        };
    }
}
