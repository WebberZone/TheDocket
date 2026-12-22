<?php

namespace App\Jobs;

use App\Enums\Feature;
use App\Jobs\Middleware\LimitConcurrentFetches;
use App\Models\Item;
use App\Services\Features;
use App\Services\LinkChecker;
use App\Services\Usage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Ask whether one saved link still answers.
 *
 * @since 0.22.0
 */
class CheckLink implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 200;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Item $item) {}

    /**
     * @since 0.22.0
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        $middleware = [
            (new WithoutOverlapping('item-link-'.$this->item->getKey()))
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
    public function handle(LinkChecker $checker): void
    {
        if (! app(Features::class)->enabled(Feature::LinkChecks)) {
            return;
        }

        $checker->check($this->item);
    }
}
