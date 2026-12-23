<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * How much one hosted library may use; null means unlimited. The hosted
 * add-on sets them per library (Library::$limits) or binds one set in the
 * container for all. Self-hosted installs never read them.
 *
 * @since 0.22.0
 */
final class UsageLimits
{
    /**
     * @since 0.22.0
     *
     * @param  ?int  $concurrentFetches  At least 1, or null for no limit: a limit of 0
     *                                   would hold every fetch back for ever, so it is refused.
     * @param  ?int  $feeds  Feed subscriptions; 0 leaves feeds out of the plan.
     * @param  ?int  $feedItemsPerDay  New articles a day from all feeds together.
     * @param  ?int  $feedItems  Articles saved by feeds the library may hold.
     * @param  ?int  $rules  Rules; 0 leaves rules out of the plan.
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public readonly ?int $items = null,
        public readonly ?int $mediaBytes = null,
        public readonly ?int $savesPerHour = null,
        public readonly ?int $concurrentFetches = null,
        public readonly ?int $feeds = null,
        public readonly ?int $feedItemsPerDay = null,
        public readonly ?int $feedItems = null,
        public readonly ?int $rules = null,
    ) {
        if ($concurrentFetches !== null && $concurrentFetches < 1) {
            throw new InvalidArgumentException('The concurrent fetch limit must be at least 1; use null for no limit.');
        }
    }
}
