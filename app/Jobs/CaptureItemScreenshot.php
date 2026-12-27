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
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CaptureItemScreenshot implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public bool $deleteWhenMissingModels = true;

    /**
     * Its own queue, so paced captures never hold up article fetches.
     */
    public const QUEUE = 'screenshots';

    /**
     * When to give up on a capture the service keeps refusing. Set by the first refusal.
     *
     * @since 0.25.1
     */
    public ?int $deadline = null;

    public function __construct(public Item $item)
    {
        $this->onQueue(self::QUEUE);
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

    public function handle(CloudflareBrowserRun $browserRun): void
    {
        $thumbnails = app(ThumbnailService::class);
        if (! app(Features::class)->enabled(Feature::Screenshots) || ! $browserRun->configured()) {
            $this->item->forceFill(['screenshot_status' => 'failed'])->saveQuietly();

            return;
        }

        // A preview is optional: one that cannot be captured is skipped, unless the service only said "not now".
        try {
            $bytes = $browserRun->capture($this->item->url);
        } catch (ScreenshotRateLimited $exception) {
            $this->later($exception);

            return;
        } catch (Throwable $exception) {
            $this->failed($exception);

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
     * Queue a fresh capture for when the service will take it: after the wait it
     * asked for, else after midnight UTC, when a day's allowance starts again.
     * The preview stays pending. A queue that runs inline cannot wait.
     *
     * @since 0.25.1
     */
    private function later(ScreenshotRateLimited $refusal): void
    {
        $this->deadline ??= now()->addDays(30)->getTimestamp();

        if (config('queue.default') === 'sync' || now()->getTimestamp() > $this->deadline) {
            $this->failed($refusal);

            return;
        }

        $seconds = $refusal->retryAfter === null
            ? now()->utc()->addDay()->startOfDay()->addMinute()->getTimestamp() - now()->getTimestamp()
            : min(86400, max(10, $refusal->retryAfter));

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
