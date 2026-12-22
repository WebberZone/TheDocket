<?php

namespace App\Services;

use App\Models\Item;
use Illuminate\Database\Eloquent\Builder;

/**
 * Removing trashed links for good.
 *
 * @since 0.22.0
 */
class Trash
{
    /**
     * Days a deleted link stays in the Trash.
     *
     * @since 0.22.0
     */
    public const RETENTION_DAYS = 30;

    /**
     * Remove everything that has been in the Trash for too long.
     *
     * @since 0.22.0
     */
    public function purgeExpired(): int
    {
        return $this->purge(Item::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::RETENTION_DAYS)));
    }

    /**
     * Remove everything in the Trash.
     *
     * @since 0.22.0
     */
    public function empty(): int
    {
        return $this->purge(Item::onlyTrashed());
    }

    /**
     * One model at a time, so each item's stored images go with it.
     *
     * @since 0.22.0
     *
     * @param  Builder<Item>  $query
     */
    private function purge(Builder $query): int
    {
        $count = 0;

        $query->withoutBodies()->chunkById(100, function ($items) use (&$count): void {
            foreach ($items as $item) {
                $item->forceDelete();
                $count++;
            }
        }, 'items.id', 'id');

        return $count;
    }
}
