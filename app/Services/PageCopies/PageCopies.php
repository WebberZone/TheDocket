<?php

namespace App\Services\PageCopies;

use App\Exceptions\FetchFailedException;
use App\Jobs\SavePageCopy;
use App\Models\Item;
use App\Services\SchedulerHeartbeat;
use App\Services\Usage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The copy of the original page kept beside an article.
 *
 * @since 0.22.0
 */
class PageCopies
{
    public function __construct(
        private readonly PageSnapshot $snapshot,
        private readonly SchedulerHeartbeat $heartbeat,
        private readonly Usage $usage,
    ) {}

    /**
     * @since 0.22.0
     */
    public static function path(Item $item): string
    {
        return $item->storageDirectory().'/page.html.gz';
    }

    /**
     * @since 0.22.0
     */
    public function dispatch(Item $item): void
    {
        if ($item->hasNoPage()) {
            return;
        }

        if (! app()->runningInConsole() && (config('queue.default') === 'sync' || ! $this->heartbeat->isHealthy())) {
            SavePageCopy::dispatchAfterResponse($item);
        } else {
            SavePageCopy::dispatch($item);
        }
    }

    /**
     * Fetch and store a copy. A failure keeps whatever copy there already is.
     *
     * @since 0.22.0
     */
    public function save(Item $item): void
    {
        if ($item->hasNoPage()) {
            return;
        }

        try {
            $contents = (string) gzencode($this->snapshot->of($item->url), 6);
        } catch (FetchFailedException $e) {
            $item->forceFill(['page_copy_error' => mb_substr($e->getMessage(), 0, 500)])->saveQuietly();

            return;
        }

        // Removed for good while it was being fetched: write nothing back.
        if (! Item::withTrashed()->whereKey($item->id)->exists()) {
            return;
        }

        $item->refresh();

        // The old copy's room is free for the new one.
        if (! $this->usage->mediaBudget($item)->fits(strlen($contents) - (int) $item->page_copy_bytes)) {
            $item->forceFill(['page_copy_error' => 'There is not enough storage left for a copy of this page.'])->saveQuietly();

            return;
        }

        Storage::disk(Item::disk())->put(self::path($item), $contents);
        $item->forceFill(['page_copy_at' => now(), 'page_copy_bytes' => strlen($contents), 'page_copy_error' => null])->saveQuietly();
    }

    /**
     * Delete every copy, and say how many there were.
     *
     * @since 0.24.0
     */
    public function deleteAll(): int
    {
        $count = 0;

        Item::withTrashed()->withoutBodies()->where('page_copy_bytes', '>', 0)->chunkById(500, function (Collection $items) use (&$count): void {
            Storage::disk(Item::disk())->delete($items->map(self::path(...))->all());
            DB::table('items')->whereIn('id', $items->modelKeys())->update(['page_copy_at' => null, 'page_copy_bytes' => 0, 'page_copy_error' => null]);
            $count += $items->count();
        }, 'items.id', 'id');

        return $count;
    }

    /**
     * @since 0.22.0
     */
    public function delete(Item $item): void
    {
        Storage::disk(Item::disk())->delete(self::path($item));
        $item->forceFill(['page_copy_at' => null, 'page_copy_bytes' => 0, 'page_copy_error' => null])->saveQuietly();
    }
}
