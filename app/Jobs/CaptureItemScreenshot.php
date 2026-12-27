<?php

namespace App\Jobs;

use App\Enums\Feature;
use App\Exceptions\ScreenshotRateLimited;
use App\Models\Item;
use App\Services\CloudflareBrowserRun;
use App\Services\Features;
use App\Services\MediaIndex;
use App\Services\ThumbnailService;
use App\Services\Usage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CaptureItemScreenshot implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public bool $deleteWhenMissingModels = true;

    /**
     * Shared by every capture, so a queue of them asks the service once.
     */
    private const PAUSED_UNTIL = 'docket:screenshots-paused-until';

    /**
     * When to stop waiting for a busy service. Set by the first wait.
     */
    public ?int $deadline = null;

    public function __construct(public Item $item) {}

    public function tries(): int
    {
        return 2;
    }

    /**
     * @return list<WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('item-screenshot-'.$this->item->getKey()))
                ->dontRelease()
                ->expireAfter($this->timeout + 30),
        ];
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30];
    }

    public function handle(CloudflareBrowserRun $browserRun): void
    {
        $thumbnails = app(ThumbnailService::class);
        if (! app(Features::class)->enabled(Feature::Screenshots) || ! $browserRun->configured()) {
            $this->item->forceFill(['screenshot_status' => 'failed'])->saveQuietly();

            return;
        }

        $wait = (int) Cache::get(self::PAUSED_UNTIL) - now()->getTimestamp();

        if ($wait > 0) {
            $this->later($wait);

            return;
        }

        try {
            $bytes = $browserRun->capture($this->item->url);
        } catch (ScreenshotRateLimited $e) {
            Cache::put(self::PAUSED_UNTIL, now()->getTimestamp() + $e->retryAfter, $e->retryAfter);
            $this->later($e->retryAfter);

            return;
        }
        $filename = hash('sha256', $bytes).'.jpg';
        $path = $this->item->storageDirectory().'/'.$filename;
        $previous = $this->item->screenshot_path;

        $budget = app(Usage::class)->mediaBudget($this->item);

        if (! $budget->fits(strlen($bytes)) && ! Storage::disk(Item::disk())->exists($path)) {
            $this->item->forceFill(['screenshot_status' => 'failed'])->saveQuietly();

            return;
        }

        $existed = $budget->limited() && Storage::disk(Item::disk())->exists($path);

        if (! Storage::disk(Item::disk())->put($path, $bytes)) {
            throw new \RuntimeException('Could not store the screenshot preview.');
        }

        if (! $existed) {
            $budget->spend(strlen($bytes));
        }

        $this->item->forceFill([
            'screenshot_path' => $filename,
            'screenshot_status' => 'ready',
            'screenshot_at' => now(),
        ])->save();

        $thumbnails->generate($this->item, $filename, $budget);

        if (is_string($previous)
            && preg_match('/^[a-f0-9]{64}\.jpg$/', $previous) === 1
            && $previous !== $filename
            && $previous !== $this->item->lead_image_path) {
            Storage::disk(Item::disk())->delete($this->item->storageDirectory().'/'.$previous);
        }

        if ($previous !== $filename && $previous !== $this->item->lead_image_path) {
            $thumbnails->delete($this->item, $previous);
        }

        app(MediaIndex::class)->syncItem($this->item);
    }

    /**
     * Queue a fresh capture for later. Being told to wait is not a failure, so
     * it uses up none of the job's tries. A queue that runs inline cannot wait.
     *
     * @since 0.25.0
     */
    private function later(int $seconds): void
    {
        $this->deadline ??= now()->addDays(2)->getTimestamp();

        if (config('queue.default') === 'sync' || now()->getTimestamp() > $this->deadline) {
            $this->item->forceFill(['screenshot_status' => 'failed'])->saveQuietly();

            return;
        }

        $next = new self($this->item);
        $next->deadline = $this->deadline;
        dispatch($next)->delay($seconds);
    }

    public function failed(?Throwable $exception): void
    {
        $this->item->forceFill(['screenshot_status' => 'failed'])->saveQuietly();
        Log::warning('Screenshot capture failed.', ['item' => $this->item->id, 'exception' => $exception ? $exception::class : null]);
    }
}
