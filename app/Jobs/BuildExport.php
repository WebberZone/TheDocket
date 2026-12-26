<?php

namespace App\Jobs;

use App\Services\Export\ExportBuilder;
use App\Services\Export\Exports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Builds one slice of an export (the full library or the zip of PDFs), the
 * same way imports run: on a queue worker where there is one, otherwise after
 * the response while its page is open.
 *
 * @since 0.23.0
 */
class BuildExport implements ShouldQueue
{
    use Queueable;

    public const LOCK = 'docket:export-work';

    public const WORK_SECONDS = 120;

    public const SLICE_SECONDS = 20;

    /** Times one checkpoint is started before the export is given up. */
    public const MAX_ATTEMPTS = 3;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public string $folder,
        public int $sequence,
        public bool $afterResponse = false,
        /** @var class-string<Exports> */
        public string $exports = Exports::class,
    ) {}

    /**
     * @since 0.23.0
     */
    public function handle(): void
    {
        $exports = app($this->exports);

        $lock = Cache::lock(self::LOCK, ($this->afterResponse ? self::SLICE_SECONDS : $this->timeout) + 60);

        if (! $lock->get()) {
            // A killed slice can hold the lock a while: look again, or the export stops here.
            if ($this->onRealQueue() && ($exports->current()['folder'] ?? null) === $this->folder) {
                dispatch(new self($this->folder, $this->sequence, exports: $this->exports))->onQueue($this->queue)->delay(30);
            }

            return;
        }

        try {
            $this->work($exports);
        } finally {
            $lock->release();
        }
    }

    private function work(Exports $exports): void
    {
        // Switched off since it was started: it waits, and expires if left.
        if (! $exports->enabled()) {
            return;
        }

        $export = $exports->current();

        // Finished, replaced, or moved on by another slice.
        if ($export === null || $export['state'] !== 'running' || $export['folder'] !== $this->folder
            || $export['sequence'] !== $this->sequence || $export['checkpoint'] === null) {
            return;
        }

        if ($export['attempts'] >= self::MAX_ATTEMPTS) {
            $exports->fail($export, $exports->stoppedMessage());

            return;
        }

        $export['attempts']++;
        $exports->write($export);
        $queued = $this->onRealQueue();
        $seconds = match (true) {
            $queued && app()->runningInConsole() => self::WORK_SECONDS,
            $queued, $this->afterResponse => self::SLICE_SECONDS,
            default => null,
        };

        @set_time_limit($seconds === null ? 0 : $this->timeout);
        ignore_user_abort(true);
        $disk = Storage::disk('local');
        $builder = $exports->builder();

        try {
            $next = $builder->build($disk->path($this->folder), $export['checkpoint'], $seconds === null ? null : microtime(true) + $seconds);
        } catch (Throwable $e) {
            report($e);

            if (($exports->current()['folder'] ?? null) !== $this->folder) {
                $disk->deleteDirectory($this->folder);

                return;
            }

            $exports->fail($export, $e::class === RuntimeException::class ? $e->getMessage() : 'The export failed. The log says why.');

            return;
        }

        if (($exports->current()['folder'] ?? null) !== $this->folder) {
            $disk->deleteDirectory($this->folder);

            return;
        }

        if ($next === null) {
            $exports->write(['state' => 'ready', 'checkpoint' => null, 'attempts' => 0, 'message' => $builder->warning(), 'size' => $disk->size($this->folder.'/'.ExportBuilder::ZIP)] + $export);
            $builder->tidy($disk->path($this->folder));
            $exports->finished();

            return;
        }

        $exports->write(['checkpoint' => $next, 'sequence' => $this->sequence + 1, 'attempts' => 0] + $export);

        if ($queued || $exports->hasWorker()) {
            dispatch(new self($this->folder, $this->sequence + 1, exports: $this->exports))->onQueue($this->queue);
        }
    }

    /**
     * Whether a queue worker is running this slice.
     *
     * @since 0.23.0
     */
    private function onRealQueue(): bool
    {
        return $this->job !== null && ! $this->job instanceof SyncJob;
    }

    /**
     * A timeout or a killed worker: try the same checkpoint again.
     *
     * @since 0.23.0
     */
    public function failed(?Throwable $exception): void
    {
        $exports = app($this->exports);
        $export = $exports->current();

        if ($export !== null && $export['folder'] === $this->folder && $export['state'] === 'running') {
            dispatch(new self($this->folder, $export['sequence'], exports: $this->exports))->onQueue($this->queue);
        }
    }
}
