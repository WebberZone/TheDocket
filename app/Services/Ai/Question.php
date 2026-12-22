<?php

namespace App\Services\Ai;

/**
 * One request to an AI provider.
 *
 * @since 0.23.0
 */
final readonly class Question
{
    /**
     * @since 0.23.0
     *
     * @param  bool  $tags  answer with a list of strings under "tags"
     */
    public function __construct(
        public string $task,
        public string $input,
        public string $model,
        public bool $tags = false,
    ) {}
}
