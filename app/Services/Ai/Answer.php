<?php

namespace App\Services\Ai;

/**
 * What came back: untrusted text, or the parts of a structured reply.
 *
 * @since 0.23.0
 */
final readonly class Answer
{
    public const DECLINED = 'declined';

    public const INCOMPLETE = 'incomplete';

    /**
     * @since 0.23.0
     *
     * @param  array<mixed>|null  $structured
     * @param  self::DECLINED|self::INCOMPLETE|null  $stopped  why there is no full answer
     */
    public function __construct(
        public string $text,
        public ?array $structured = null,
        public ?string $stopped = null,
    ) {}
}
