<?php

namespace App\Services;

use App\Jobs\OptimizeMedia;
use Illuminate\Support\Facades\DB;
use Throwable;

class MediaOptimizationBatch
{
    private const BATCH = 'media_optimization_batches';

    private const TARGETS = 'media_optimization_batch_items';

    public function start(?array $ids): bool
    {
        return DB::transaction(function () use ($ids): bool {
            $batch = DB::table(self::BATCH)->lockForUpdate()->first();
            if ($batch->running) {
                return false;
            }

            $images = DB::table('media_images')
                ->where('is_screenshot', false)
                ->whereNotIn('item_id', DB::table('items')->whereNotNull('deleted_at')->select('id'))
                ->where(fn ($query) => $query->where('is_featured', true)->orWhere('is_inline', true))
                ->where(fn ($query) => $query->where('filename', 'like', '%.jpg')->orWhere('filename', 'like', '%.png'));

            if ($ids !== null) {
                $images->whereIn('id', $ids);
            }

            DB::table(self::TARGETS)->delete();
            $total = DB::table(self::TARGETS)->insertUsing(['media_image_id'], $images->select('id'));
            $this->begin($batch->run + 1, $total, [
                'total' => $total, 'converted' => 0, 'skipped' => 0, 'failed' => 0, 'saved' => 0,
            ]);

            return true;
        });
    }

    public function retry(): bool
    {
        return DB::transaction(function (): bool {
            $batch = DB::table(self::BATCH)->lockForUpdate()->first();
            if ($batch->running || ! $batch->failed) {
                return false;
            }

            DB::table(self::TARGETS)->update(['failed' => false]);
            $this->begin($batch->run + 1, $batch->failed, ['failed' => 0]);

            return true;
        });
    }

    private function begin(int $run, int $pending, array $counts): void
    {
        DB::table(self::BATCH)->where('id', 1)->update($counts + [
            'run' => $run, 'running' => $pending > 0,
        ]);

        if ($pending > 0) {
            OptimizeMedia::enqueue($run);
        }
    }

    public function status(): ?array
    {
        $batch = DB::table(self::BATCH)->where('run', '>', 0)->first([
            'total', 'converted', 'skipped', 'failed', 'saved', 'running',
        ]);

        if (! $batch) {
            return null;
        }

        $batch->running = (bool) $batch->running;

        return (array) $batch;
    }

    public function process(int $run, MediaOptimizer $optimizer): bool
    {
        if (! DB::table(self::BATCH)->where('run', $run)->where('running', true)->exists()) {
            return false;
        }

        $targets = DB::table(self::TARGETS)->where('failed', false);
        $ids = (clone $targets)->orderBy('media_image_id')->limit(20)->pluck('media_image_id');

        foreach ($ids as $id) {
            try {
                $result = $optimizer->optimise($id);
            } catch (Throwable $exception) {
                report($exception);
                $result = ['status' => 'failed', 'saved' => 0];
            }

            DB::transaction(function () use ($run, $id, $result): void {
                $status = $result['status'];
                $target = DB::table(self::TARGETS)->where('media_image_id', $id);
                if ($status === 'failed') {
                    $target->update(['failed' => true]);
                } else {
                    $target->delete();
                }
                DB::table(self::BATCH)->where('run', $run)->incrementEach([
                    $status => 1, 'saved' => $result['saved'],
                ]);
            });
        }

        if ($targets->exists()) {
            return true;
        }

        DB::table(self::BATCH)->where('run', $run)->update(['running' => false]);

        return false;
    }

    public function fail(int $run): void
    {
        DB::transaction(function () use ($run): void {
            $batch = DB::table(self::BATCH)->where('run', $run)->where('running', true)->lockForUpdate()->first();
            if ($batch) {
                DB::table(self::TARGETS)->update(['failed' => true]);
                DB::table(self::BATCH)->where('run', $run)->update([
                    'running' => false, 'failed' => DB::table(self::TARGETS)->count(),
                ]);
            }
        });
    }
}
