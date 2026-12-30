<?php

use App\Enums\Feature;
use App\Jobs\SyncHighlights;
use App\Models\EmailCapture;
use App\Models\SignIn;
use App\Services\BackupSettings;
use App\Services\DailyEmail;
use App\Services\Export\Exports;
use App\Services\Features;
use App\Services\Feeds\FeedPoller;
use App\Services\ImportStatus;
use App\Services\LinkChecker;
use App\Services\SchedulerHeartbeat;
use App\Services\Sync\Destinations;
use App\Services\Trash;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| Driven by one system cron on the server:
|   * * * * * cd /var/www/docket && php artisan schedule:run >> /dev/null 2>&1
|
| Backups run in the owner's time zone, everything else in UTC. The heartbeat is touched every minute so the
| dashboard can warn when this cron stops running.
|
| Queue and backup events are only registered once installation has
| finished — the marker file is checked directly (this file loads for
| EVERY artisan command, including the installer itself, when there is
| no .env or database yet, so no query may happen here). Before that
| point only the heartbeat runs, which is harmless.
|
| With docket.queue.via_scheduler on (the default), the same cron also
| drains the queue every minute — no systemd/supervisor worker needed.
| queue:work exits once the queue is empty (and at --max-time either way),
| so this is a reaper, not a daemon; withoutOverlapping keeps a slow run
| from piling up. Set DOCKET_QUEUE_VIA_SCHEDULER=false when a dedicated
| worker service runs instead. It is registered only under a real CLI:
| its runInBackground needs proc_open, which shared hosts often disable —
| the web cron URL drains the queue inside the web request instead.
|
| Links that have been in the Trash for 30 days are removed hourly, as are
| import uploads nobody started within a day, exports after a day, and email
| captures after 30.
| Feeds that are due are queued every 15 minutes, and links due a check hourly.
|
| Prune old backups first, then take the new one, then verify the newest
| backup is fresh enough (emails if not). BackupSettings has already put the
| chosen day and hour in the config.
|
*/

$installed = is_file(rtrim((string) config('docket.install.state_path'), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'installed');

Schedule::call(fn () => app(SchedulerHeartbeat::class)->beat())->name('docket:heartbeat')->everyMinute();

if ($installed) {
    if (config('docket.queue.via_scheduler') && app()->runningInConsole()) {
        Schedule::command('queue:work --stop-when-empty --tries=3 --timeout=300 --max-time=55')
            ->everyMinute()
            ->withoutOverlapping(10)
            ->runInBackground();

        // Beside the fetches, not behind them.
        Schedule::command('docket:screenshots')
            ->everyMinute()
            ->withoutOverlapping(10)
            ->runInBackground();
    }

    // In-process, so it also runs from the web cron URL. It covers the current
    // library only: running the schedule for each one is the add-on's job.
    Schedule::call(fn () => app(FeedPoller::class)->dispatchDue())->name('docket:poll-feeds')->everyFifteenMinutes();
    Schedule::call(fn () => app(LinkChecker::class)->dispatchDue())->name('docket:check-links')->hourly();
    // The scheduler reads a returned false as a failure, and "nothing to send" is not one.
    Schedule::call(function (): void {
        app(DailyEmail::class)->sendDue();
    })->name('docket:daily-email')->hourly();
    Schedule::call(function (): void {
        if (app(Features::class)->enabled(Feature::HighlightSync) && app(Destinations::class)->sending() !== []) {
            SyncHighlights::dispatch();
        }
    })->name('docket:sync-highlights')->hourly();
    Schedule::call(fn () => app(Trash::class)->purgeExpired())->name('docket:empty-trash')->hourly();
    Schedule::call(fn () => SignIn::prune())->name('docket:prune-sign-ins')->daily();
    Schedule::call(fn () => app(ImportStatus::class)->discardPending(ImportStatus::PENDING_HOURS))->name('docket:purge-uploads')->hourly();
    Schedule::call(fn () => app(Exports::class)->purge())->name('docket:purge-exports')->hourly();
    Schedule::call(function (): void {
        // Captures are kept while the feature is off.
        if (app(Features::class)->enabled(Feature::EmailCapture)) {
            EmailCapture::query()->where('created_at', '<=', now()->subDays(EmailCapture::RETENTION_DAYS))->delete();
        }
    })->name('docket:purge-email')->hourly();

    if (config('docket.updates.auto_check') && ! config('docket.hosted')) {
        Schedule::command('docket:check-updates')->dailyAt('06:15')->withoutOverlapping(1440);
    }

    $offsite = config('filesystems.disks.offsite', []);
    $backupsConfigured = filled($offsite['bucket'] ?? null)
        && filled($offsite['key'] ?? null)
        && filled($offsite['secret'] ?? null);

    if ($backupsConfigured) {
        $zone = (string) config('docket.backup.timezone', config('docket.timezone'));

        Schedule::command('backup:clean')->cron(BackupSettings::cron(-30))->timezone($zone)->withoutOverlapping(1440);
        Schedule::command('backup:run')->cron(BackupSettings::cron())->timezone($zone)->withoutOverlapping(1440);
        Schedule::command('backup:monitor')->cron(BackupSettings::cron(360))->timezone($zone)->withoutOverlapping(1440);
    }
}
