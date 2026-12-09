<?php

namespace App\Jobs;

use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketImporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A Pocket CSV uploaded in the browser (or each CSV from Pocket's ZIP, one
 * after another), imported in the background so a
 * large file cannot run into the web server's or the proxy's time limit.
 *
 * On a real queue each job works for at most WORK_SECONDS, then queues the
 * rest of the file as a fresh job starting from where it stopped, so no
 * single job comes near $timeout (or the queue's retry_after). Run any
 * other way (the sync queue, or after the response on a host with no
 * working cron), it imports the whole file in one go.
 *
 * Re-running rows is harmless: links already in Docket only gain tags.
 */
class ImportPocketCsv implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds of importing per queued job before handing over.
     */
    public const WORK_SECONDS = 120;

    public int $timeout = 300;

    /**
     * A failure is recorded on the Import page rather than retried: the
     * owner can upload the file again, which skips what already arrived.
     */
    public int $tries = 1;

    /**
     * @param  string  $path  the upload, on the private disk
     * @param  array<string, int>  $columns  header name => column position
     * @param  array<string, int>  $counts  the running ImportResult
     * @param  list<array{path: string, offset: int, columns: array<string, int>}>  $remaining  the ZIP's other CSV files, already checked
     */
    public function __construct(
        public string $path,
        public int $offset,
        public array $columns,
        public array $counts = [],
        public array $remaining = [],
    ) {}

    public function handle(PocketImporter $importer, ImportStatus $status): void
    {
        // On a real queue the worker's --timeout governs; run any other way
        // (after the response, with no working cron) the job does the
        // whole upload itself, so PHP's own limit must not cut it short.
        @set_time_limit($this->onRealQueue() ? $this->timeout + 30 : 0);
        ignore_user_abort(true);

        $result = ImportResult::fromArray($this->counts);
        $deadline = $this->onRealQueue() ? microtime(true) + self::WORK_SECONDS : null;

        try {
            $next = $importer->importRows(Storage::disk('local')->path($this->path), $this->offset, $this->columns, $result, $deadline);
        } catch (Throwable $exception) {
            $this->recordFailure($status, $result, $exception);

            return;
        }

        if ($next === null) {
            Storage::disk('local')->delete($this->path);

            if ($this->remaining !== []) {
                $status->progress($result);
                [$file, $rest] = [$this->remaining[0], array_slice($this->remaining, 1)];
                $this->continueWith(new self($file['path'], $file['offset'], $file['columns'], $result->toArray(), $rest));

                return;
            }

            $this->removeUploadFolder();
            $status->finish($result);

            return;
        }

        $status->progress($result);
        $this->continueWith(new self($this->path, $next, $this->columns, $result->toArray(), $this->remaining));
    }

    /**
     * Hand the rest of the upload on. Queued only when this job itself
     * came off a real queue, so a worker is known to exist; otherwise
     * (after the response, with no working cron) it carries on here, or
     * the rest would wait on a queue that nothing is working.
     */
    protected function continueWith(self $next): void
    {
        if ($this->onRealQueue()) {
            dispatch($next);

            return;
        }

        dispatch_sync($next);
    }

    /**
     * Something outside handle() (a timeout) ended the job.
     */
    public function failed(?Throwable $exception): void
    {
        $this->recordFailure(app(ImportStatus::class), ImportResult::fromArray($this->counts), $exception);
    }

    protected function recordFailure(ImportStatus $status, ImportResult $result, ?Throwable $exception): void
    {
        if ($exception !== null) {
            report($exception);
        }

        Storage::disk('local')->delete([$this->path, ...array_column($this->remaining, 'path')]);
        $this->removeUploadFolder();
        $status->fail($result, 'The import stopped before the end of the file. Upload it again to carry on: links already imported are skipped.');
    }

    /**
     * A ZIP's CSV files are unpacked into a folder of their own under
     * imports/; a single CSV upload sits in imports/ itself.
     */
    protected function removeUploadFolder(): void
    {
        $folder = dirname($this->path);

        if ($folder !== 'imports' && str_starts_with($folder, 'imports/')) {
            Storage::disk('local')->deleteDirectory($folder);
        }
    }

    protected function onRealQueue(): bool
    {
        return $this->job !== null && ! $this->job instanceof SyncJob;
    }
}
