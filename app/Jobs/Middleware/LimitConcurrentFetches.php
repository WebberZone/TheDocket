<?php

namespace App\Jobs\Middleware;

use App\Jobs\CheckLink;
use App\Jobs\FetchItemContent;
use App\Jobs\RestoreItemImages;
use App\Jobs\SavePageCopy;
use App\Services\Usage;
use Closure;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;

/**
 * Holds a library to its number of fetches running at once. A fetch over the
 * limit goes back on the queue: as a new job, so waiting uses no attempts, or
 * released if it is unique, so it keeps its lock.
 *
 * @since 0.22.0
 */
class LimitConcurrentFetches
{
    private const RETRY_SECONDS = 30;

    /**
     * @since 0.22.0
     */
    public function __construct(private readonly int $limit) {}

    /** @return list<WithoutOverlapping|self> */
    public static function forJob(string $key, int $timeout): array
    {
        $middleware = [(new WithoutOverlapping($key))->dontRelease()->expireAfter($timeout + 60)];
        $limit = app(Usage::class)->limits()->concurrentFetches;

        if ($limit !== null) {
            $middleware[] = new self($limit);
        }

        return $middleware;
    }

    /**
     * @since 0.22.0
     *
     * @param  Closure(FetchItemContent|SavePageCopy|CheckLink|RestoreItemImages): mixed  $next
     */
    public function handle(FetchItemContent|SavePageCopy|CheckLink|RestoreItemImages $job, Closure $next): void
    {
        for ($slot = 0; $slot < $this->limit; $slot++) {
            $lock = Cache::lock('docket:fetch-slot:'.$slot, $job->timeout + 60);

            if ($lock->get()) {
                try {
                    $next($job);
                } finally {
                    $lock->release();
                }

                return;
            }
        }

        // The sync queue ignores delays, so the wait is on the database queue.
        // A new job would lose the unique lock, so a unique one is released instead.
        if ($job instanceof ShouldBeUniqueUntilProcessing && config('queue.default') !== 'sync') {
            $job->release(self::RETRY_SECONDS);

            return;
        }

        // Sent through the bus, not dispatch(): a unique job still holds its own lock here.
        $again = $job instanceof RestoreItemImages ? new RestoreItemImages($job->item, $job->pdf) : new ($job::class)($job->item);
        app(Dispatcher::class)->dispatch(
            $again
                ->onConnection(config('queue.default') === 'sync' ? 'database' : null)
                ->delay(self::RETRY_SECONDS)
        );
    }
}
