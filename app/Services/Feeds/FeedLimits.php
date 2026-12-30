<?php

namespace App\Services\Feeds;

use App\Enums\ItemSource;
use App\Models\Feed;
use App\Models\Item;
use App\Models\Setting;
use App\Services\Libraries;
use App\Services\Usage;
use App\Support\DisplayDate;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * How much feeds may take: subscriptions, new articles a day and articles
 * held. The stricter of the plan's and the owner's own limit applies; null
 * means none. For the owner 0 means no limit, for a plan it means none.
 *
 * @since 0.23.0
 */
class FeedLimits
{
    private const DAY = 'system.feeds.day';

    public function __construct(private readonly Usage $usage) {}

    /**
     * @since 0.23.0
     */
    public function subscriptions(): ?int
    {
        return $this->strictest('feeds.max', $this->usage->limits()->feeds);
    }

    /**
     * @since 0.23.0
     */
    public function perDay(): ?int
    {
        return $this->strictest('feeds.items_per_day', $this->usage->limits()->feedItemsPerDay);
    }

    /**
     * @since 0.23.0
     */
    public function held(): ?int
    {
        return $this->strictest('feeds.max_items', $this->usage->limits()->feedItems);
    }

    /**
     * How many more feeds may be followed, or null for any number.
     *
     * @since 0.23.0
     */
    public function subscriptionRoom(): ?int
    {
        $limit = $this->subscriptions();

        return $limit === null ? null : max(0, $limit - Feed::query()->count());
    }

    /**
     * Why no more feeds can be followed.
     *
     * @since 0.23.0
     */
    public function refusal(): string
    {
        return $this->usage->limits()->feeds === 0
            ? 'Feeds are not part of your plan.'
            : 'You follow as many feeds as your limit allows. Remove one first.';
    }

    /**
     * How many more articles feeds may save now, or null for any number.
     *
     * @since 0.23.0
     */
    public function room(): ?int
    {
        $rooms = [];

        if (($perDay = $this->perDay()) !== null) {
            $rooms[] = max(0, $perDay - $this->savedToday());
        }

        if (($held = $this->held()) !== null) {
            $rooms[] = max(0, $held - $this->heldCount());
        }

        return $rooms === [] ? null : min($rooms);
    }

    /**
     * @since 0.23.0
     */
    public function savedToday(): int
    {
        $value = Setting::query()->where('key', self::DAY)->value('value');

        return is_array($value) && ($value['date'] ?? null) === DisplayDate::today()->toDateString() ? (int) $value['saved'] : 0;
    }

    /**
     * Count an article toward today. Kept apart from the items, so deleting
     * one does not make room for another the same day.
     *
     * @since 0.23.0
     */
    public function recordSave(): void
    {
        Setting::query()->updateOrCreate(['key' => self::DAY], ['value' => ['date' => DisplayDate::today()->toDateString(), 'saved' => $this->savedToday() + 1]]);
    }

    /**
     * Articles feeds have saved that are still here, the Trash included.
     *
     * @since 0.23.0
     */
    public function heldCount(): int
    {
        return Item::withTrashed()->where('source', ItemSource::Feed)->count();
    }

    /**
     * One at a time for each library, so parallel polls cannot together pass
     * a limit.
     *
     * @since 0.23.0
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws LockTimeoutException
     */
    public function exclusively(Closure $callback): mixed
    {
        return Cache::lock('docket:feeds:'.(app(Libraries::class)->current()->key ?? 'default'), 600)->block(30, $callback);
    }

    private function strictest(string $setting, ?int $plan): ?int
    {
        $own = (int) settings($setting);

        if ($own <= 0) {
            return $plan;
        }

        return $plan === null ? $own : min($own, $plan);
    }
}
