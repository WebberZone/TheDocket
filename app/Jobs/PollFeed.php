<?php

namespace App\Jobs;

use App\Enums\Feature;
use App\Models\Feed;
use App\Services\Features;
use App\Services\Feeds\FeedPoller;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Check one feed.
 *
 * @since 0.22.0
 */
class PollFeed implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $feedId) {}

    /**
     * @since 0.22.0
     */
    public function handle(FeedPoller $poller): void
    {
        if (! app(Features::class)->enabled(Feature::Feeds)) {
            return;
        }

        $feed = Feed::query()->find($this->feedId);

        if ($feed !== null) {
            $poller->check($feed);
        }
    }
}
