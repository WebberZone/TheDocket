<?php

namespace App\Jobs;

use App\Enums\Feature;
use App\Jobs\Middleware\LimitConcurrentFetches;
use App\Models\Item;
use App\Services\Features;
use App\Services\LinkChecker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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
        return LimitConcurrentFetches::forJob('item-link-'.$this->item->getKey(), $this->timeout);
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
