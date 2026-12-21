<?php

namespace App\Jobs;

use App\Jobs\Middleware\LimitConcurrentFetches;
use App\Models\Item;
use App\Services\PageCopies\PageCopies;
use App\Services\Usage;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Keep a copy of an item's original page.
 *
 * @since 0.22.0
 */
class SavePageCopy implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public bool $deleteWhenMissingModels = true;

    /** How long a queued copy stops another being queued, if it is never run. */
    public int $uniqueFor = 3600;

    public function __construct(public Item $item) {}

    /**
     * @since 0.22.0
     */
    public function uniqueId(): string
    {
        return (string) $this->item->getKey();
    }

    /**
     * A copy makes many requests, so it takes a fetch slot, and only one runs
     * for an item at a time.
     *
     * @since 0.22.0
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        $middleware = [
            (new WithoutOverlapping('item-page-'.$this->item->getKey()))
                ->dontRelease()
                ->expireAfter($this->timeout + 60),
        ];
        $limit = app(Usage::class)->limits()->concurrentFetches;

        if ($limit !== null) {
            $middleware[] = new LimitConcurrentFetches($limit);
        }

        return $middleware;
    }

    /**
     * @since 0.22.0
     */
    public function handle(PageCopies $copies): void
    {
        @set_time_limit($this->timeout);
        ignore_user_abort(true);

        $copies->save($this->item);
    }
}
