<?php

namespace App\Jobs;

use App\Enums\Feature;
use App\Services\Features;
use App\Services\Sync\NotionSync;
use App\Services\Sync\ReadwiseSync;
use App\Services\Sync\SyncException;
use App\Services\Sync\SyncSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Send new and changed highlights to each service that is turned on. One run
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
    public function handle(SyncSettings $settings, ReadwiseSync $readwise, NotionSync $notion): void
    {
        if (! app(Features::class)->enabled(Feature::HighlightSync)) {
            return;
        }

        foreach (['readwise' => $readwise, 'notion' => $notion] as $service => $sync) {
            if (! $settings->enabled($service)) {
                continue;
            }

            try {
                [$sent, $refused] = $sync->run(time() + 110);
                $settings->record($service, $refused === 0 ? "{$sent} sent." : "{$sent} sent, {$refused} refused.");
            } catch (SyncException $e) {
                $settings->record($service, $e->getMessage());
            }
        }
    }
}
