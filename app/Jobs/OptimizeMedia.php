<?php

namespace App\Jobs;

use App\Services\MediaOptimizationBatch;
use App\Services\MediaOptimizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

class OptimizeMedia implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(public int $run) {}

    public static function enqueue(int $run): void
    {
        self::dispatch($run)->onConnection(config('queue.default') === 'sync' ? 'database' : null);
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('media-optimisation'))->releaseAfter(5)->expireAfter(150)];
    }

    public function handle(MediaOptimizationBatch $batch, MediaOptimizer $optimizer): void
    {
        if ($batch->process($this->run, $optimizer)) {
            self::enqueue($this->run);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(MediaOptimizationBatch::class)->fail($this->run);
    }
}
