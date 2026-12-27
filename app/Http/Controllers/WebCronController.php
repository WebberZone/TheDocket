<?php

namespace App\Http\Controllers;

use App\Services\Installer;
use App\Services\SchedulerHeartbeat;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The web cron endpoint for hosts without a crontab: an external pinger
 * (cron-job.org, UptimeRobot, the host's own "URL cron") hits
 * GET /api/cron/{token} every minute. The token is a server-side secret
 * only the owner can read (Settings page, or the file in storage/), so a
 * wrong one gets the same 404 as an unknown route.
 *
 * The response leaves immediately; the scheduler runs first, outside the
 * queue lock so a long drain cannot make a daily task miss its window.
 * The queue is drained INLINE here rather than by the scheduled
 * `queue:work` event, because
 * that event needs proc_open for its background process — exactly the
 * function shared hosts disable. schedule:run is still called for the
 * other events (backups etc.); where proc_open is blocked those fail,
 * which the README warns about.
 */
class WebCronController extends Controller
{
    /**
     * Seconds the queue drain may keep taking new jobs.
     */
    public const MAX_DRAIN_SECONDS = 50;

    /**
     * How long the queue-drain lock outlives a run that never releases it.
     * The scheduler runs outside this lock so a long fetch cannot cause
     * it to miss a daily event.
     */
    public const LOCK_SECONDS = 900;

    public function __invoke(string $token, Installer $installer): Response
    {
        if (! $this->isInstalled($installer) || ! hash_equals($installer->cronToken(), $token)) {
            abort(404);
        }

        app()->terminating(function (): void {
            @set_time_limit(self::LOCK_SECONDS);
            ignore_user_abort(true);

            try {
                app(SchedulerHeartbeat::class)->beat();
                Artisan::call('schedule:run');
            } catch (\Throwable $e) {
                Log::warning('Web cron scheduler failed: '.$e->getMessage());
            }

            $lock = Cache::lock('docket:web-cron-queue', self::LOCK_SECONDS);

            if (! $lock->get()) {
                return;
            }

            try {
                Artisan::call('queue:work', [
                    '--stop-when-empty' => true,
                    '--tries' => 3,
                    '--sleep' => 0,
                    '--max-time' => self::MAX_DRAIN_SECONDS,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Web cron queue drain failed: '.$e->getMessage());
            } finally {
                // Release once the work is done — the TTL only guards a
                // run that died; holding it the whole time would make
                // every ping for the next fifteen minutes a no-op.
                $lock->release();
            }

            // Paced, so under its own lock: it must not keep the next ping from fetching.
            $screenshots = Cache::lock('docket:web-cron-screenshots', self::LOCK_SECONDS);

            if (! $screenshots->get()) {
                return;
            }

            try {
                Artisan::call('docket:screenshots');
            } catch (\Throwable $e) {
                Log::warning('Web cron screenshot drain failed: '.$e->getMessage());
            } finally {
                $screenshots->release();
            }
        });

        return response('OK', 200, ['Content-Type' => 'text/plain']);
    }

    protected function isInstalled(Installer $installer): bool
    {
        try {
            return $installer->isInstalled();
        } catch (\Throwable) {
            return false;
        }
    }
}
