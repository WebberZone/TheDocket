<?php

namespace App\Services;

use App\Exceptions\UsageLimitReached;
use App\Models\Item;
use App\Support\MediaBudget;
use App\Support\UsageLimits;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Checks the current library against its usage limits. Only hosted mode has
 * any. Reaching one refuses something new; nothing is ever deleted.
 *
 * @since 0.22.0
 */
class Usage
{
    private const SAVES_KEY = 'docket:saves';

    /**
     * The limits in force: none at all unless hosted. The current library's
     * own come first, then the container binding.
     *
     * @since 0.22.0
     */
    public function limits(): UsageLimits
    {
        if (! config('docket.hosted')) {
            return new UsageLimits();
        }

        return app(Libraries::class)->current()->limits ?? app(UsageLimits::class);
    }

    /**
     * Refuse a new link when a limit is reached.
     *
     * @since 0.22.0
     *
     * @throws UsageLimitReached
     */
    public function assertCanSave(): void
    {
        $limits = $this->limits();

        if ($limits->items !== null && Item::query()->count() >= $limits->items) {
            throw new UsageLimitReached("Nothing was saved: this library has reached its limit of {$limits->items} saved links. Delete some to make room.");
        }

        if ($this->storageFull()) {
            throw new UsageLimitReached('Nothing was saved: this library has used all of its image storage. Remove some images in the Media library to make room.');
        }

        if ($limits->savesPerHour !== null && $this->saves()->tooManyAttempts(self::SAVES_KEY, $limits->savesPerHour)) {
            $minutes = (int) max(1, ceil($this->saves()->availableIn(self::SAVES_KEY) / 60));

            throw new UsageLimitReached("Nothing was saved: the limit is {$limits->savesPerHour} new links an hour. Try again in {$minutes} ".($minutes === 1 ? 'minute.' : 'minutes.'), 429);
        }
    }

    /**
     * Count a new link towards the hourly limit.
     *
     * @since 0.22.0
     */
    public function recordSave(): void
    {
        if ($this->limits()->savesPerHour !== null) {
            $this->saves()->hit(self::SAVES_KEY, 3600);
        }
    }

    /**
     * How many more links a bulk import may add, or null when unlimited.
     *
     * @since 0.22.0
     */
    public function itemsRemaining(): ?int
    {
        if ($this->storageFull()) {
            return 0;
        }

        $limit = $this->limits()->items;

        return $limit === null ? null : max(0, $limit - Item::query()->count());
    }

    /**
     * The room one job has for new media files, thumbnails included. Measured
     * once, when first needed. The item's own files are read from disk, as they
     * are not indexed until its job ends.
     *
     * @since 0.22.0
     */
    public function mediaBudget(Item $item): MediaBudget
    {
        return new MediaBudget($this->limits()->mediaBytes, function () use ($item): int {
            $used = (int) DB::table('media_images')->where('item_id', '!=', $item->id)->sum('bytes');
            $disk = Storage::disk(Item::disk());

            foreach ($disk->allFiles($item->storageDirectory()) as $path) {
                $used += $disk->size($path);
            }

            return $used;
        });
    }

    private function storageFull(): bool
    {
        $limit = $this->limits()->mediaBytes;

        return $limit !== null && (int) DB::table('media_images')->sum('bytes') >= $limit;
    }

    // Built on each use so it follows the current library's cache.
    private function saves(): RateLimiter
    {
        return new RateLimiter(Cache::store());
    }
}
