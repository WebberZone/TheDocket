<?php

namespace App\Services\Export;

use App\Enums\Feature;
use App\Models\Item;
use App\Services\Features;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A full library export made every week, with the newest few kept, so an owner
 * can go back to how the library was before a mistake.
 *
 * @since 0.24.0
 */
class AutoExports extends Exports
{
    public const KEY = 'system.export.automatic';

    public const KEPT_IN = 'automatic-exports';

    public const DAYS = 7;

    public const KEEP = 4;

    public function __construct(ExportBuilder $builder)
    {
        parent::__construct($builder);
    }

    /**
     * @since 0.24.0
     */
    public function enabled(): bool
    {
        return app(Features::class)->enabled(Feature::AutoExports);
    }

    /**
     * Start this week's export. An empty library is left alone, so it never
     * pushes out the copies made before it was emptied. A failed one is
     * discarded after a day, and tried again.
     *
     * @since 0.24.0
     */
    public function startDue(): void
    {
        // One left behind by a worker that stopped before moving it.
        $this->finished();
        $newest = $this->kept()[0]['date'] ?? null;

        if (! $this->enabled() || ! $this->hasWorker() || $this->current() !== null
            || ($newest !== null && Carbon::parse($newest)->gt(today()->subDays(self::DAYS))) || ! Item::query()->exists()) {
            return;
        }

        try {
            $this->start();
        } catch (RuntimeException $e) {
            $this->fail(['state' => 'failed', 'folder' => self::ROOT.'/'.Str::uuid(), 'checkpoint' => null, 'sequence' => 1, 'attempts' => 0, 'message' => null, 'size' => 0], $e->getMessage());
        }
    }

    /**
     * Put a finished export with the others and delete the oldest.
     *
     * @since 0.24.0
     */
    public function finished(): void
    {
        $file = $this->file();

        if ($file === null) {
            return;
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory(self::KEPT_IN);
        $disk->delete($this->path(today()->toDateString()));
        $disk->move($file, $this->path(today()->toDateString()));
        $this->discard();

        foreach (array_slice($this->kept(), self::KEEP) as $old) {
            $disk->delete($this->path($old['date']));
        }
    }

    /**
     * Delete those past their time, even with the feature off or the library
     * empty, so a deleted link does not stay in one for good.
     *
     * @since 0.24.0
     */
    public function deleteOld(): void
    {
        foreach ($this->kept() as $export) {
            if (Carbon::parse($export['date'])->lt(today()->subDays(self::KEEP * self::DAYS + self::DAYS))) {
                Storage::disk('local')->delete($this->path($export['date']));
            }
        }
    }

    /**
     * The exports there are to download, newest first.
     *
     * @since 0.24.0
     *
     * @return list<array{date: string, size: int}>
     */
    public function kept(): array
    {
        $disk = Storage::disk('local');
        $files = array_filter($disk->files(self::KEPT_IN), fn (string $file): bool => preg_match('/^\d{4}-\d\d-\d\d\.zip$/', basename($file)) === 1);
        rsort($files);

        return array_map(fn (string $file): array => ['date' => basename($file, '.zip'), 'size' => $disk->size($file)], $files);
    }

    /**
     * @since 0.24.0
     */
    public function path(string $date): string
    {
        return self::KEPT_IN.'/'.$date.'.zip';
    }

    /**
     * @since 0.24.0
     */
    protected function queue(): ?string
    {
        return config('docket.auto_exports.queue');
    }

    /**
     * @since 0.24.0
     */
    public function stoppedMessage(): string
    {
        return 'This server stopped the export before it could finish. It is tried again tomorrow.';
    }
}
