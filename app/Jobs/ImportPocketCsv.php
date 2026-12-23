<?php

namespace App\Jobs;

use App\Enums\ImportFormat;
use App\Http\Controllers\ImportController;
use App\Services\Import\DocketJsonConverter;
use App\Services\Import\FormatDetector;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketExportArchive;
use App\Services\PocketImporter;
use App\Services\Restore\DocketZip;
use App\Services\Restore\Restorer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Imports an upload (a CSV, each CSV from Pocket's ZIP in turn, or another
 * service's export turned into a CSV first) in the background, a slice at a time, from the checkpoint ImportStatus
 * keeps. Each slice saves a new checkpoint before it ends, so a process
 * killed part-way loses at most one slice, and re-reading those rows is
 * harmless: links already in Docket only gain tags.
 *
 * - On a real queue a slice lasts WORK_SECONDS, well inside $timeout and
 *   the queue's retry_after, then queues the next one; SLICE_SECONDS when
 *   that queue is drained inside a web request (the cron URL). A queued
 *   slice that is killed resumes from the checkpoint (see failed()).
 * - With no queue worker (no cron, or the sync queue), a slice runs after
 *   the response for SLICE_SECONDS, short enough for a shared host's
 *   request limit, and the Import page starts the next one each time it
 *   refreshes.
 * - Dispatched synchronously with neither (only tests do this), the whole
 *   upload is imported at once.
 */
class ImportPocketCsv implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds of importing per queued job before handing over.
     */
    public const WORK_SECONDS = 120;

    /**
     * Seconds of importing per after-response slice.
     */
    public const SLICE_SECONDS = 20;

    /**
     * Only one slice works at a time.
     */
    public const LOCK = 'docket:import-work';

    /**
     * Seconds one conversion may take, and so how long its lock is held.
     */
    public const CONVERT_SECONDS = 900;

    /**
     * Times a conversion is started before the file is given up on.
     */
    public const MAX_CONVERSIONS = 2;

    /**
     * Restarts from the same checkpoint before the import is given up.
     */
    public const MAX_RESTARTS = 3;

    public int $timeout = 300;

    /**
     * A failure is recorded on the Import page rather than retried: the
     * owner can upload the file again, which skips what already arrived.
     */
    public int $tries = 1;

    /**
     * @param  int  $sequence  the checkpoint this slice starts from
     * @param  bool  $afterResponse  running after a web response, with no queue worker
     */
    public function __construct(
        public int $sequence,
        public bool $afterResponse = false,
    ) {}

    public function handle(PocketImporter $importer, ImportStatus $status): void
    {
        // Held a minute past the longest slice this one may run, so a
        // slice killed by the host frees it soon after.
        $lock = Cache::lock(self::LOCK, ($this->afterResponse ? self::SLICE_SECONDS : $this->timeout) + 60);

        if (! $lock->get()) {
            // Another slice is working. A queued slice looks again shortly
            // (and stops if that one moved the checkpoint on); the Import
            // page starts after-response slices again as it refreshes.
            if ($this->onRealQueue()) {
                dispatch(new self($this->sequence))->delay(30);
            }

            return;
        }

        try {
            $this->work($importer, $status);
        } finally {
            $lock->release();
        }
    }

    /**
     * Something outside handle() (a timeout) ended the job.
     */
    public function failed(?Throwable $exception): void
    {
        $status = app(ImportStatus::class);
        $current = $status->current();
        $sequence = $status->resumableSequence();

        // Killed or timed out (a worker restart, a host's request limit on
        // the cron URL): the checkpoint is intact, so carry on from it, up
        // to MAX_RESTARTS times in a row without getting any further.
        if ($current !== null && $sequence !== null && $status->restarts() < self::MAX_RESTARTS) {
            $status->advance($sequence + 1, $current['checkpoint'], ImportResult::fromArray($current['counts']), $status->restarts() + 1);
            dispatch(new self($sequence + 1));

            return;
        }

        $this->recordFailure($status, ImportResult::fromArray($current['counts'] ?? []), $exception);
    }

    protected function work(PocketImporter $importer, ImportStatus $status): void
    {
        // Finished, failed, replaced by a newer upload, or overtaken by
        // another slice that already moved the checkpoint on.
        if ($status->resumableSequence() !== $this->sequence) {
            return;
        }

        $current = (array) $status->current();
        // A queue drained inside a web request (the cron URL on hosts
        // without crontab) is under the host's request limit too.
        $seconds = match (true) {
            $this->onRealQueue() && app()->runningInConsole() => self::WORK_SECONDS,
            $this->onRealQueue(), $this->afterResponse => self::SLICE_SECONDS,
            default => null,
        };

        @set_time_limit($seconds === null ? 0 : $seconds + 60);
        ignore_user_abort(true);

        $deadline = $seconds === null ? null : microtime(true) + $seconds;
        $result = ImportResult::fromArray($current['counts']);
        ['file' => $file, 'remaining' => $remaining] = $current['checkpoint'];
        $unpacked = (int) ($current['checkpoint']['unpacked'] ?? 0);
        $disk = Storage::disk('local');

        // On the sync queue a "queued" fetch would run inside this slice:
        // the fetches wait on the database queue instead, for a worker.
        $fetchConnection = config('queue.default') === 'sync' ? 'database' : null;

        try {
            while (true) {
                if (isset($file['entry'])) {
                    [$file, $unpacked] = $this->unpack($file, $remaining, $unpacked, $result, $importer, $status);
                }

                if (isset($file['convert'])) {
                    $converted = $this->convert($file, $remaining, $unpacked, $result, $importer, $status);

                    if ($converted === null) {
                        return;
                    }

                    $file = $converted;

                    // A conversion that used up the slice may have outlasted
                    // its lock too: leave the rows to the next slice.
                    if ($deadline !== null) {
                        @set_time_limit($seconds + 60);

                        if (microtime(true) >= $deadline) {
                            $next = $file['offset'];

                            break;
                        }
                    }
                }

                $next = array_key_exists('restore', $file)
                    ? app(Restorer::class)->run(dirname($disk->path($file['path'])), $file['restore'] === null ? null : $disk->path($file['restore']), $file['offset'], $result, $deadline, $fetchConnection)
                    : $importer->importRows($disk->path($file['path']), $file['offset'], $file['columns'], $result, $deadline, $fetchConnection);

                if ($next !== null) {
                    $file['offset'] = $next;

                    break;
                }

                if ($remaining === []) {
                    // Removes the last file with the checkpoint.
                    $status->finish($result);

                    return;
                }

                // Save the move to the next part before deleting the one
                // just finished, so a slice killed between the two leaves
                // a checkpoint whose file still exists. The sequence stays
                // this slice's own: it is still the one working.
                $finished = $file['path'];
                $file = array_shift($remaining);
                $status->advance($this->sequence, ['file' => $file, 'remaining' => $remaining, 'unpacked' => $unpacked], $result);
                $disk->delete($finished);

                if ($deadline !== null && microtime(true) >= $deadline) {
                    break;
                }
            }
        } catch (Throwable $exception) {
            $this->recordFailure($status, $result, $exception);

            return;
        }

        $status->advance($this->sequence + 1, ['file' => $file, 'remaining' => $remaining, 'unpacked' => $unpacked], $result);

        // Hand on through the queue only where a worker is known to run.
        if ($this->onRealQueue() || ImportController::hasQueueWorker()) {
            dispatch(new self($this->sequence + 1));
        }
    }

    /**
     * Unpack a file from Pocket's ZIP and read its header, then save the
     * checkpoint so the work is not repeated. A slice killed part-way
     * through leaves the checkpoint still naming the ZIP entry, so the
     * next one unpacks that file again from the start.
     *
     * @param  array{path: string, offset: int, columns: array<string, int>, zip?: string, entry?: string}  $file
     * @param  list<array{path: string, offset: int, columns: array<string, int>, zip?: string, entry?: string}>  $remaining
     * @return array{0: array{path: string, offset: int, columns: array<string, int>}, 1: int}
     */
    protected function unpack(array $file, array $remaining, int $unpacked, ImportResult $result, PocketImporter $importer, ImportStatus $status): array
    {
        $disk = Storage::disk('local');
        $archive = app(PocketExportArchive::class);
        $zip = (string) ($file['zip'] ?? '');

        $unpacked += $archive->extractEntry($disk->path($zip), (string) $file['entry'], $disk->path($file['path']), $archive->budget() - $unpacked);
        [$columns, $offset] = $importer->header($disk->path($file['path']));
        $file = ['path' => $file['path'], 'offset' => $offset, 'columns' => $columns];

        $status->advance($this->sequence, ['file' => $file, 'remaining' => $remaining, 'unpacked' => $unpacked], $result);

        // The ZIP goes once every file has been taken out of it.
        if (array_filter($remaining, fn (array $next): bool => isset($next['entry'])) === []) {
            $disk->delete($zip);
        }

        return [$file, $unpacked];
    }

    /**
     * Turn another service's export into the rows file, then save the
     * checkpoint so it is done once. Only one conversion of a file runs at
     * a time, and one that keeps dying is reported instead of repeated.
     *
     * @since 0.22.0
     *
     * @param  array{path: string, offset: int, columns: array<string, int>, convert: array{source: string, format: string, options?: array<string, mixed>, attempts?: int}}  $file
     * @param  list<array<string, mixed>>  $remaining
     * @return array{path: string, offset: int, columns: array<string, int>, restore?: string|null, zip?: string}|null null when there is nothing for this slice to do
     */
    protected function convert(array $file, array $remaining, int $unpacked, ImportResult $result, PocketImporter $importer, ImportStatus $status): ?array
    {
        $disk = Storage::disk('local');
        $source = $file['convert']['source'];
        $lock = Cache::lock('docket:import-convert:'.sha1($source), self::CONVERT_SECONDS);

        if (! $lock->get()) {
            if ($this->onRealQueue()) {
                dispatch(new self($this->sequence))->delay(30);
            }

            return null;
        }

        try {
            // Read again under the lock: another slice may have finished it.
            if (! $this->isConverting($status, $source)) {
                return null;
            }

            $convert = $status->current()['checkpoint']['file']['convert'];
            $attempts = (int) ($convert['attempts'] ?? 0);

            if ($attempts >= self::MAX_CONVERSIONS) {
                $status->fail($result, 'Docket could not read that file in the time this server allows. '
                    .(config('docket.hosted') ? 'Contact support to import it.' : 'Split it into smaller files, or import it with php artisan docket:import.'));

                return null;
            }

            $convert['attempts'] = $attempts + 1;
            $status->advance($this->sequence, ['file' => ['convert' => $convert] + $file, 'remaining' => $remaining, 'unpacked' => $unpacked], $result);

            @set_time_limit(self::CONVERT_SECONDS);

            if ($convert['format'] === ImportFormat::DocketJson->value) {
                return $this->prepareRestore($file, $source, $remaining, $unpacked, $result, $status);
            }

            // Written aside and renamed, so the rows file is never partial.
            $partial = $file['path'].'.part';
            app(FormatDetector::class)->convert(ImportFormat::from($convert['format']), $disk->path($source), $disk->path($partial), $result, $convert['options'] ?? []);

            if (! $this->isConverting($status, $source)) {
                $disk->delete($partial);

                return null;
            }

            $disk->move($partial, $file['path']);
            [$columns, $offset] = $importer->header($disk->path($file['path']));
            $file = ['path' => $file['path'], 'offset' => $offset, 'columns' => $columns];

            $status->advance($this->sequence, ['file' => $file, 'remaining' => $remaining, 'unpacked' => $unpacked], $result);
            $disk->delete($source);

            return $file;
        } finally {
            $lock->release();
        }
    }

    /**
     * Get Docket's own export ready to restore. An Everything zip is kept, as
     * its files are read from it link by link; a JSON file is done with.
     *
     * @since 0.23.0
     *
     * @param  array{path: string}  $file
     * @param  list<array<string, mixed>>  $remaining
     * @return array{path: string, offset: int, columns: array<string, int>, restore: string|null, zip?: string}|null
     */
    private function prepareRestore(array $file, string $source, array $remaining, int $unpacked, ImportResult $result, ImportStatus $status): ?array
    {
        $disk = Storage::disk('local');
        $folder = dirname($file['path']);
        $zip = DocketZip::recognises($disk->path($source)) ? $source : null;
        $json = $source;

        if ($zip !== null) {
            $archive = app(DocketZip::class);
            $archive->check($disk->path($zip));
            $json = $folder.'/'.DocketZip::JSON;
            $handle = $archive->open($disk->path($zip));
            $whole = $archive->extract($handle, DocketZip::JSON, $disk->path($json));
            $handle->close();

            if (! $whole) {
                throw new RuntimeException('That zip is damaged: its docket.json cannot be read. Download the export again, or make a new one.');
            }
        }

        app(DocketJsonConverter::class)->prepare($disk->path($json), $disk->path($folder), $result);

        if (! $this->isConverting($status, $source)) {
            return null;
        }

        $file = ['path' => $file['path'], 'offset' => 0, 'columns' => [], 'restore' => $zip] + ($zip === null ? [] : ['zip' => $zip]);
        $status->advance($this->sequence, ['file' => $file, 'remaining' => $remaining, 'unpacked' => $unpacked], $result);
        $disk->delete($json);

        return $file;
    }

    /**
     * Whether this slice's import still waits for that file's conversion.
     */
    private function isConverting(ImportStatus $status, string $source): bool
    {
        return $status->resumableSequence() === $this->sequence
            && ($status->current()['checkpoint']['file']['convert']['source'] ?? null) === $source;
    }

    protected function recordFailure(ImportStatus $status, ImportResult $result, ?Throwable $exception): void
    {
        if ($exception !== null) {
            report($exception);
        }

        // Docket's own explanations (a ZIP past the size cap, a full disk)
        // are shown; anything else stays in the log.
        $reason = $exception !== null && $exception::class === RuntimeException::class ? $exception->getMessage().' ' : '';

        $status->fail($result, $reason.'The import stopped before the end of the file. Upload it again to carry on: links already imported are skipped.');
    }

    protected function onRealQueue(): bool
    {
        return $this->job !== null && ! $this->job instanceof SyncJob;
    }
}
