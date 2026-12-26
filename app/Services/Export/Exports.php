<?php

namespace App\Services\Export;

use App\Jobs\BuildExport;
use App\Models\Item;
use App\Models\Setting;
use App\Services\SchedulerHeartbeat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The full library export: one at a time, kept in private storage until a day
 * has passed or another is started. Its state is one row in the settings
 * table, moved on by BuildExport a slice at a time. PdfExports is the same
 * for the zip of PDFs.
 *
 * @since 0.23.0
 *
 * @phpstan-type Export array{state: string, folder: string, updated_at?: string, checkpoint: array<string, mixed>|null, sequence: int, attempts: int, message: string|null, size: int}
 */
class Exports
{
    public const KEY = 'system.export.status';

    public const ROOT = 'exports';

    public const HOURS = 24;

    public function __construct(private readonly ZipExport $builder) {}

    /**
     * Discard the last export and begin another.
     *
     * @since 0.23.0
     *
     * @throws RuntimeException when there is not enough disk space
     */
    public function start(): void
    {
        $this->discard();
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::ROOT);
        $free = $this->freeSpace($disk->path(self::ROOT));
        $needed = $this->builder->estimate();

        if ($free !== null && $free < $needed) {
            throw new RuntimeException(sprintf('There is not enough disk space: the export needs about %d MB and %d MB is free.', (int) ceil($needed / 1048576), intdiv((int) $free, 1048576)));
        }

        $this->write([
            'state' => 'running', 'folder' => self::ROOT.'/'.Str::uuid(), 'checkpoint' => $this->builder->begin(),
            'sequence' => 1, 'attempts' => 0, 'message' => null, 'size' => 0,
        ]);
        $this->dispatch();
    }

    /**
     * @since 0.23.0
     *
     * @return Export|null
     */
    public function current(): ?array
    {
        $value = Setting::query()->where('key', static::KEY)->value('value');

        return is_array($value) && isset($value['state'], $value['folder']) ? $value : null;
    }

    /**
     * The finished zip's path on the local disk, if there is one to download.
     *
     * @since 0.23.0
     */
    public function file(): ?string
    {
        $export = $this->current();
        $path = $export === null || $export['state'] !== 'ready' ? null : $export['folder'].'/'.ExportBuilder::ZIP;

        return $path !== null && Storage::disk('local')->exists($path) && ! $this->expired($export) ? $path : null;
    }

    /**
     * How far a running export has got, in words.
     *
     * @since 0.23.0
     */
    public function progress(): ?string
    {
        $export = $this->current();

        if ($export === null || $export['state'] !== 'running') {
            return null;
        }

        $at = $export['checkpoint'];

        return sprintf('Making your export: %d of %d items.', Item::query()->where('id', '<=', $at['last'] ?? 0)->count(), Item::query()->count());
    }

    /**
     * Carry a running export on from the Export page when nothing else will.
     *
     * @since 0.23.0
     */
    public function resume(): void
    {
        $export = $this->current();

        if ($export === null || $export['state'] !== 'running') {
            return;
        }

        if (! $this->hasWorker() || Carbon::parse($export['updated_at'] ?? 'now')->lt(now()->subMinutes(5))) {
            dispatch(new BuildExport($export['folder'], $export['sequence'], afterResponse: true, exports: static::class))->afterResponse();
        }
    }

    /**
     * @since 0.23.0
     *
     * @param  Export  $export
     */
    public function write(array $export): void
    {
        Setting::query()->updateOrCreate(['key' => static::KEY], ['value' => ['updated_at' => now()->toIso8601String()] + $export]);
    }

    /**
     * @since 0.23.0
     *
     * @param  Export  $export
     */
    public function fail(array $export, string $message): void
    {
        Storage::disk('local')->deleteDirectory($export['folder']);
        $this->write(['state' => 'failed', 'checkpoint' => null, 'message' => $message] + $export);
    }

    /**
     * Delete exports of any kind older than a day, and anything left behind,
     * including a command line export's folder that nothing has written to for
     * two days.
     *
     * @since 0.23.0
     */
    public function purge(): void
    {
        $keep = [];

        foreach ([Exports::class, PdfExports::class, AutoExports::class] as $kind) {
            $exports = app($kind);
            $export = $exports->current();

            if ($export !== null && $this->expired($export)) {
                $exports->discard();
            } elseif ($export !== null) {
                $keep[] = $export['folder'];
            }
        }

        foreach (Storage::disk('local')->directories(self::ROOT) as $folder) {
            if (! in_array($folder, $keep, true) && (! str_starts_with(basename($folder), 'cli-') || self::abandoned($folder))) {
                Storage::disk('local')->deleteDirectory($folder);
            }
        }

        app(AutoExports::class)->deleteOld();
    }

    /**
     * What writes the zip.
     *
     * @since 0.23.0
     */
    public function builder(): ZipExport
    {
        return $this->builder;
    }

    /**
     * Whether this kind of export is offered now.
     *
     * @since 0.23.0
     */
    public function enabled(): bool
    {
        return true;
    }

    /**
     * What happens once the zip is ready.
     *
     * @since 0.24.0
     */
    public function finished(): void {}

    /**
     * What a server that keeps killing the export says.
     *
     * @since 0.23.0
     */
    public function stoppedMessage(): string
    {
        return 'This server stopped the export before it could finish. '
            .(config('docket.hosted') ? 'Contact support to get your export.' : 'Make it with php artisan docket:export instead.');
    }

    /**
     * Whether nothing in that folder has been written to for two days.
     *
     * @since 0.23.0
     */
    public static function abandoned(string $folder): bool
    {
        $disk = Storage::disk('local');
        clearstatcache();
        $times = [(int) @filemtime($disk->path($folder)), ...array_map(fn (string $file): int => (int) @filemtime($disk->path($file)), $disk->allFiles($folder))];

        return max($times) < time() - 2 * 86400;
    }

    /**
     * @since 0.23.0
     */
    public function discard(): void
    {
        $export = $this->current();

        if ($export !== null) {
            Storage::disk('local')->deleteDirectory($export['folder']);
            Setting::query()->where('key', static::KEY)->delete();
        }
    }

    /**
     * Free bytes where exports are written, or null when the host will not say.
     *
     * @since 0.23.0
     */
    public function freeSpace(string $path): ?float
    {
        $free = function_exists('disk_free_space') ? @disk_free_space($path) : false;

        return $free === false ? null : $free;
    }

    /**
     * @since 0.23.0
     */
    public function dispatch(int $sequence = 1): void
    {
        $export = $this->current();

        if ($export === null) {
            return;
        }

        if ($this->hasWorker()) {
            dispatch(new BuildExport($export['folder'], $sequence, exports: static::class))->onQueue($this->queue());
        } else {
            dispatch(new BuildExport($export['folder'], $sequence, afterResponse: true, exports: static::class))->afterResponse();
        }
    }

    /**
     * The queue its jobs wait on, or null for the usual one.
     *
     * @since 0.24.0
     */
    protected function queue(): ?string
    {
        return null;
    }

    /**
     * The same test imports use.
     *
     * @since 0.23.0
     */
    public function hasWorker(): bool
    {
        return config('queue.default') !== 'sync' && app(SchedulerHeartbeat::class)->isHealthy();
    }

    /**
     * @param  Export  $export
     */
    private function expired(array $export): bool
    {
        $hours = $export['state'] === 'running' ? self::HOURS * 2 : self::HOURS;

        return Carbon::parse($export['updated_at'] ?? 'now')->lt(now()->subHours($hours));
    }
}
