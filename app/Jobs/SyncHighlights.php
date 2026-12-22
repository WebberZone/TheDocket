<?php

namespace App\Jobs;

use App\Enums\Feature;
use App\Services\Features;
use App\Services\Sync\Destinations;
use App\Services\Sync\SyncException;
use App\Services\Sync\SyncSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Send new and changed highlights to each connected destination. One run
 * at a time, so nothing is added twice.
 *
 * @since 0.22.0
 */
class SyncHighlights implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @since 0.22.0
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('highlight-sync'))->dontRelease()->expireAfter($this->timeout + 60)];
    }

    /**
     * @since 0.22.0
     */
    public function handle(SyncSettings $settings, Destinations $destinations): void
    {
        if (! app(Features::class)->enabled(Feature::HighlightSync)) {
            return;
        }

        foreach ($destinations->sending() as $id => $destination) {
            try {
                [$sent, $refused] = $destination->run(time() + 110);
                $settings->record($id, $refused === 0 ? "{$sent} sent." : "{$sent} sent, {$refused} refused.");
            } catch (SyncException $e) {
                $settings->record($id, $e->getMessage(), true);
            }
        }
    }
}
