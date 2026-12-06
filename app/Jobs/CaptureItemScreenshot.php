<?php

namespace App\Jobs;

use App\Models\Item;
use App\Services\CloudflareBrowserRun;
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
        if (! settings('screenshots.enabled') || ! $browserRun->configured()) {
            $this->item->forceFill(['screenshot_status' => 'failed'])->saveQuietly();

            return;
        }

        $bytes = $browserRun->capture($this->item->url);
        $filename = hash('sha256', $bytes).'.jpg';
        $path = $this->item->storageDirectory().'/'.$filename;
        $previous = $this->item->screenshot_path;

        if (! Storage::disk(Item::DISK)->put($path, $bytes)) {
            throw new \RuntimeException('Could not store the screenshot preview.');
        }

        $this->item->forceFill([
            'screenshot_path' => $filename,
            'screenshot_status' => 'ready',
            'screenshot_at' => now(),
        ])->save();

        if (is_string($previous)
            && preg_match('/^[a-f0-9]{64}\.jpg$/', $previous) === 1
            && $previous !== $filename
            && $previous !== $this->item->lead_image_path) {
            Storage::disk(Item::DISK)->delete($this->item->storageDirectory().'/'.$previous);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->item->forceFill(['screenshot_status' => 'failed'])->saveQuietly();
        Log::warning('Screenshot capture failed.', ['item' => $this->item->id, 'exception' => $exception ? $exception::class : null]);
    }
}
