<?php

namespace App\Support;

use Closure;

/**
 * The room one job has left for new media files. The used figure is read once,
 * on first use, then each file written is spent from it.
 *
 * Jobs running at the same moment each see the room as it was when they
 * started, so together they can overshoot the limit by what they write.
 *
 * @since 0.22.0
 */
final class MediaBudget
{
    private ?int $used = null;

    /**
     * @since 0.22.0
     *
     * @param  ?int  $limit  Bytes allowed in all, or null for no limit.
     * @param  Closure(): int  $measure  Bytes already used; only called when there is a limit.
     */
    public function __construct(private readonly ?int $limit, private readonly Closure $measure) {}

    /**
     * Whether there is a limit to keep to.
     *
     * @since 0.22.0
     */
    public function limited(): bool
    {
        return $this->limit !== null;
    }

    /**
     * Whether a file of this size still fits.
     *
     * @since 0.22.0
     */
    public function fits(int $bytes): bool
    {
        if ($this->limit === null) {
            return true;
        }

        $this->used ??= ($this->measure)();

        return $this->used + $bytes <= $this->limit;
    }

    /**
     * Count a file that has been written.
     *
     * @since 0.22.0
     */
    public function spend(int $bytes): void
    {
        if ($this->limit !== null) {
            $this->used = ($this->used ?? ($this->measure)()) + $bytes;
        }
    }
}
