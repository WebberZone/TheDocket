<?php

namespace App\Support;

/**
 * How much one hosted library may use; null means unlimited. The hosted
 * add-on binds its own values in the container. Self-hosted installs never
 * read them.
 *
 * @since 0.22.0
 */
final class UsageLimits
{
    /**
     * @since 0.22.0
     */
    public function __construct(
        public readonly ?int $items = null,
        public readonly ?int $mediaBytes = null,
        public readonly ?int $savesPerHour = null,
        public readonly ?int $concurrentFetches = null,
    ) {}
}
