<?php

namespace App\Services;

use App\Exceptions\UsageLimitReached;
use App\Models\Item;
use App\Support\MediaBudget;
use App\Support\UsageLimits;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\ConnectionInterface;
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

    private const LOCK_KEY = 'docket:save-lock:';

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
     * Run a check-and-create step for one library at a time, so parallel
     * saves cannot together pass the item or hourly limit. Without either
     * limit it just runs.
     *
     * @since 0.22.0
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws UsageLimitReached
     */
    public function exclusively(Closure $callback): mixed
    {
        $limits = $this->limits();

        if ($limits->items === null && $limits->savesPerHour === null) {
            return $callback();
        }

        try {
            return Cache::lock(self::LOCK_KEY.(app(Libraries::class)->current()->key ?? 'default'), 10)->block(5, $callback);
        } catch (LockTimeoutException) {
            throw new UsageLimitReached(__('Nothing was saved: :app is busy with other saves. Try again in a moment.'), 429, 5);
        }
    }

    /**
     * Refuse a new link when a limit is reached. Links and files in the Trash
     * still count, or deleting and restoring would get past the limits.
     *
     * @since 0.22.0
     *
     * @throws UsageLimitReached
     */
    public function assertCanSave(): void
    {
        $limits = $this->limits();

        if ($limits->items !== null && Item::withTrashed()->count() >= $limits->items) {
            throw new UsageLimitReached("Nothing was saved: this library has reached its limit of {$limits->items} saved links. Delete some and empty the Trash to make room.");
        }

        if ($this->storageFull()) {
            throw new UsageLimitReached('Nothing was saved: this library has used all of its storage. Open Storage in the menu to see what takes up space and make room.');
        }

        if ($limits->savesPerHour !== null && $this->saves()->tooManyAttempts(self::SAVES_KEY, $limits->savesPerHour)) {
            $seconds = max(1, $this->saves()->availableIn(self::SAVES_KEY));
            $minutes = (int) ceil($seconds / 60);

            throw new UsageLimitReached("Nothing was saved: the limit is {$limits->savesPerHour} new links an hour. Try again in {$minutes} ".($minutes === 1 ? 'minute.' : 'minutes.'), 429, $seconds);
        }
    }

    /**
     * Count a new link toward the hourly limit.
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

        return $limit === null ? null : max(0, $limit - Item::withTrashed()->count());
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
            $used = self::total()
                - (int) DB::table('media_images')->where('item_id', $item->id)->sum('bytes')
                - (int) DB::table('items')->where('id', $item->id)->sum(DB::raw('page_copy_bytes + pdf_bytes'));
            $disk = Storage::disk(Item::disk());

            foreach ($disk->allFiles($item->storageDirectory()) as $path) {
                $used += $disk->size($path);
            }

            return $used;
        });
    }

    /**
     * Whether the library has no room left.
     *
     * @since 0.24.0
     */
    public function storageFull(): bool
    {
        $limit = $this->limits()->mediaBytes;

        return $limit !== null && self::total() >= $limit;
    }

    private static function total(): int
    {
        return array_sum(self::bytes(DB::connection()));
    }

    /**
     * What a library holds, as the limits count it. The database counts too,
     * less the space it keeps to reuse, so article text is not free.
     *
     * @since 0.24.0
     *
     * @return array{links: int, trashed: int, bytes: array{database: int, images: int, copies: int, pdfs: int}}
     */
    public static function measure(ConnectionInterface $db): array
    {
        return [
            'links' => $db->table('items')->count(),
            'trashed' => $db->table('items')->whereNotNull('deleted_at')->count(),
            'bytes' => self::bytes($db),
        ];
    }

    /** @return array{database: int, images: int, copies: int, pdfs: int} */
    private static function bytes(ConnectionInterface $db): array
    {
        $files = $db->table('items')->selectRaw('sum(page_copy_bytes) as copies, sum(pdf_bytes) as pdfs')->first();

        return [
            'database' => (int) $db->scalar('select (p.page_count - f.freelist_count) * s.page_size from pragma_page_count p, pragma_freelist_count f, pragma_page_size s'),
            'images' => (int) $db->table('media_images')->sum('bytes'),
            'copies' => (int) $files->copies,
            'pdfs' => (int) $files->pdfs,
        ];
    }

    // Built on each use so it follows the current library's cache.
    private function saves(): RateLimiter
    {
        return new RateLimiter(Cache::store());
    }
}
