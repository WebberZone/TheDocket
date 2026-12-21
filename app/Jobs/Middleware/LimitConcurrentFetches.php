<?php

namespace App\Jobs\Middleware;

use App\Jobs\FetchItemContent;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Holds a library to its number of fetches running at once. A fetch over the
 * limit goes back on the queue as a new job, so waiting uses no attempts.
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

    /**
     * @since 0.22.0
     *
     * @param  Closure(FetchItemContent): mixed  $next
     */
    public function handle(FetchItemContent $job, Closure $next): void
    {
        for ($slot = 0; $slot < max(1, $this->limit); $slot++) {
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
        dispatch(new FetchItemContent($job->item))
            ->onConnection(config('queue.default') === 'sync' ? 'database' : null)
            ->delay(self::RETRY_SECONDS);
    }
}
