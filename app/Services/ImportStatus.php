<?php

namespace App\Services;

use App\Models\Setting;
use App\Services\Export\Exports;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Where a browser upload of a Pocket export is up to, now that the import
 * runs in the background. One row in the settings table: the state, the
 * running counts, when it last moved and, while it runs, a checkpoint.
 *
 * The checkpoint is the file being read, the byte offset to carry on from,
 * and the ZIP's other CSV files still to do. It is saved after every slice
 * of work, so an import whose process is killed (a host's request limit,
 * a worker restart) picks up from the last checkpoint instead of dying.
 * The sequence number goes up with each checkpoint: a slice that was
 * handed an older number has been overtaken and stops without working.
 *
 * A file from Pocket's ZIP also names the uploaded ZIP and its entry there
 * until a slice has unpacked it; "unpacked" counts the bytes written so
 * far against the size cap.
 *
 * Another service's export names the upload and its format under "convert"
 * until a slice has turned it into the rows file at "path".
 *
 * @phpstan-type FileToImport array{path: string, offset: int, columns: array<string, int>, zip?: string, entry?: string, restore?: string|null, convert?: array{source: string, format: string, options?: array<string, mixed>, attempts?: int}}
 * @phpstan-type Checkpoint array{file: FileToImport, remaining: list<FileToImport>, unpacked?: int}
 */
class ImportStatus
{
    public const KEY = 'system.import.status';

    /**
     * A running import that has not moved for this long may be replaced
     * by a new upload; until then only it can run.
     */
    public const STALE_AFTER_MINUTES = 15;

    /** An upload nobody started is deleted after this long. */
    public const PENDING_HOURS = 24;

    /**
     * Begin importing $files in order, discarding the leftovers of an
     * abandoned earlier import.
     *
     * @param  non-empty-list<FileToImport>  $files
     */
    public function start(array $files): void
    {
        $this->discardOtherUploads(array_column($files, 'path'));

        $this->write('running', new ImportResult(), checkpoint: [
            'file' => $files[0],
            'remaining' => array_slice($files, 1),
        ], sequence: 1);
    }

    /**
     * Record how far the import got. A slice that has been overtaken, or
     * whose import has ended, changes nothing.
     *
     * @param  Checkpoint  $checkpoint
     */
    public function advance(int $sequence, array $checkpoint, ImportResult $result, int $restarts = 0): void
    {
        $current = $this->current();

        if ($current !== null && ($current['state'] !== 'running' || (int) ($current['sequence'] ?? 0) > $sequence)) {
            return;
        }

        $this->write('running', $result, checkpoint: $checkpoint, sequence: $sequence, restarts: $restarts);
    }

    /**
     * How many times in a row a slice was stopped from outside (killed,
     * timed out) without moving the checkpoint on.
     */
    public function restarts(): int
    {
        return (int) ($this->current()['restarts'] ?? 0);
    }

    /**
     * Marked finished before its files go, so a process killed between
     * the two never leaves "running" pointing at deleted files.
     */
    public function finish(ImportResult $result): void
    {
        $checkpoint = $this->current()['checkpoint'] ?? null;
        $this->write('finished', $result);
        $this->discardFiles($checkpoint);
    }

    public function fail(ImportResult $result, string $message): void
    {
        $checkpoint = $this->current()['checkpoint'] ?? null;
        $this->write('failed', $result, $message);
        $this->discardFiles($checkpoint);
    }

    /**
     * @return array{state: string, counts: array<string, int>, message: string|null, updated_at: string, checkpoint?: Checkpoint|null, sequence?: int, restarts?: int}|null
     */
    public function current(): ?array
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');

        return is_array($value) && isset($value['state'], $value['updated_at']) ? $value : null;
    }

    public function isRunning(): bool
    {
        $current = $this->current();

        return $current !== null
            && $current['state'] === 'running'
            && Carbon::parse($current['updated_at'])->gt(now()->subMinutes(self::STALE_AFTER_MINUTES));
    }

    /**
     * The checkpoint's sequence number when there is an import to carry on.
     */
    public function resumableSequence(): ?int
    {
        $current = $this->current();

        return $current !== null && $current['state'] === 'running' && ! empty($current['checkpoint'])
            ? (int) ($current['sequence'] ?? 0)
            : null;
    }

    /**
     * Seconds since the import last moved.
     */
    public function secondsSinceUpdate(): int
    {
        $current = $this->current();

        return $current === null ? PHP_INT_MAX : (int) Carbon::parse($current['updated_at'])->diffInSeconds(now(), true);
    }

    /**
     * Delete uploads still waiting for their columns, or left behind. The
     * files of a running import stay, and so do the command line's folders
     * unless they were abandoned.
     *
     * @since 0.22.0
     *
     * @param  int|null  $olderThanHours  keep anything newer than this
     */
    public function discardPending(?int $olderThanHours = null): void
    {
        $disk = Storage::disk('local');
        $current = $this->current();
        $checkpoint = $current !== null && $current['state'] === 'running' ? ($current['checkpoint'] ?? null) : null;
        $keep = $checkpoint === null ? [] : array_column([$checkpoint['file'], ...$checkpoint['remaining']], 'path');
        $keepFolders = array_map('dirname', $keep);
        $cutoff = $olderThanHours === null ? null : now()->subHours($olderThanHours)->getTimestamp();
        $old = fn (array $files): bool => $cutoff === null
            || array_filter($files, fn (string $path): bool => $disk->lastModified($path) > $cutoff) === [];

        foreach ($disk->files('imports') as $path) {
            if (! in_array($path, $keep, true) && $old([$path])) {
                $disk->delete($path);
            }
        }

        foreach ($disk->directories('imports') as $folder) {
            if (! in_array($folder, $keepFolders, true) && (str_starts_with(basename($folder), 'cli-') ? Exports::abandoned($folder) : $old($disk->allFiles($folder)))) {
                $disk->deleteDirectory($folder);
            }
        }
    }

    /**
     * One browser import runs at a time, so anything else in imports/ is
     * left over from one that was abandoned or killed before it started
     * (a ZIP unpacked, then the request cut off). The command line
     * unpacks into imports/cli-* folders of its own, which go only once
     * abandoned.
     *
     * @param  list<string>  $keep
     */
    protected function discardOtherUploads(array $keep): void
    {
        $disk = Storage::disk('local');
        $keepFolders = array_map('dirname', $keep);

        foreach ($disk->files('imports') as $path) {
            if (! in_array($path, $keep, true)) {
                $disk->delete($path);
            }
        }

        foreach ($disk->directories('imports') as $folder) {
            if (! in_array($folder, $keepFolders, true) && (! str_starts_with(basename($folder), 'cli-') || Exports::abandoned($folder))) {
                $disk->deleteDirectory($folder);
            }
        }
    }

    /**
     * Delete the uploaded files a checkpoint refers to.
     *
     * @param  Checkpoint|null  $checkpoint
     */
    protected function discardFiles(?array $checkpoint): void
    {
        if (! is_array($checkpoint)) {
            return;
        }

        $disk = Storage::disk('local');

        foreach ([$checkpoint['file'], ...$checkpoint['remaining']] as $file) {
            $disk->delete(array_filter([$file['path'], $file['zip'] ?? null, $file['convert']['source'] ?? null]));
            $folder = dirname($file['path']);

            // A ZIP's CSV files sit in a folder of their own.
            if ($folder !== 'imports' && str_starts_with($folder, 'imports/')) {
                $disk->deleteDirectory($folder);
            }
        }
    }

    /**
     * @param  Checkpoint|null  $checkpoint
     */
    protected function write(string $state, ImportResult $result, ?string $message = null, ?array $checkpoint = null, int $sequence = 0, int $restarts = 0): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => [
            'state' => $state,
            'counts' => $result->toArray(),
            'message' => $message,
            'updated_at' => now()->toIso8601String(),
            'checkpoint' => $checkpoint,
            'sequence' => $sequence,
            'restarts' => $restarts,
        ]]);
    }
}
