<?php

namespace App\Services;

use App\Enums\Feature;
use App\Jobs\CaptureItemScreenshot;
use App\Models\Item;
use Illuminate\Support\Facades\Log;
use Throwable;

class ScreenshotDispatcher
{
    public function __construct(
        private readonly CloudflareBrowserRun $browserRun,
        private readonly SchedulerHeartbeat $heartbeat,
    ) {}

    public function dispatch(Item $item): string
    {
        // An email or uploaded file has no page, and its address stays here.
        if ($item->hasNoPage()) {
            return 'no-page';
        }

        if (! app(Features::class)->enabled(Feature::Screenshots) || ! $this->browserRun->configured()) {
            return 'unavailable';
        }

        $now = now();
        $cutoff = $now->copy()->subMinutes(max(1, (int) config('docket.screenshots.cooldown_minutes', 5)));
        $updated = Item::query()
            ->whereKey($item->getKey())
            ->where(function ($query) use ($cutoff): void {
                $query->whereNull('screenshot_requested_at')->orWhere('screenshot_requested_at', '<=', $cutoff);
            })
            ->update([
                'screenshot_status' => 'pending',
                'screenshot_requested_at' => $now,
                'updated_at' => $now,
            ]);

        if ($updated === 0) {
            return 'cooldown';
        }

        $item->refresh();

        try {
            if (! app()->runningInConsole() && (config('queue.default') === 'sync' || ! $this->heartbeat->isHealthy())) {
                CaptureItemScreenshot::dispatchAfterResponse($item);
            } else {
                CaptureItemScreenshot::dispatch($item);
            }
        } catch (Throwable $exception) {
            $item->forceFill(['screenshot_status' => 'failed'])->saveQuietly();
            Log::warning('Could not queue screenshot capture.', ['item' => $item->id, 'exception' => $exception::class]);

            return 'failed';
        }

        return 'queued';
    }
}
