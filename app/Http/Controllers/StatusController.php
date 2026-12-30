<?php

namespace App\Http\Controllers;

use App\Services\CloudflareBrowserRun;
use App\Services\Installer;
use App\Services\SchedulerHeartbeat;
use App\Support\DisplayDate;
use App\Support\Docket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class StatusController extends Controller
{
    public function __invoke(SchedulerHeartbeat $heartbeat): View
    {
        return view('status', $this->report($heartbeat));
    }

    /**
     * What System status shows; the dashboard card counts its problems.
     *
     * @since 0.28.0
     *
     * @return array<string, mixed>
     */
    public function report(SchedulerHeartbeat $heartbeat): array
    {
        $database = ['label' => 'Database', 'state' => 'ok', 'detail' => 'Connected'];
        $databaseDetail = match (DB::getDriverName()) {
            'sqlite' => 'SQLite',
            'mysql' => 'MySQL',
            'pgsql' => 'PostgreSQL',
            'sqlsrv' => 'SQL Server',
            default => ucfirst(DB::getDriverName()),
        };
        $search = ['label' => 'Full-text search', 'state' => 'unknown', 'detail' => 'Not checked'];

        try {
            DB::select('select 1');
            $search['state'] = DB::getDriverName() === 'sqlite' ? 'ok' : 'unknown';
            $search['detail'] = DB::getDriverName() === 'sqlite' ? 'SQLite FTS5 is available' : 'Search is provided by the configured database';
            if (DB::getDriverName() === 'sqlite') {
                $databaseDetail .= ' '.(string) DB::selectOne('select sqlite_version() as version')->version;
                DB::select('select count(*) from items_fts');
            }
        } catch (\Throwable) {
            $database = ['label' => 'Database', 'state' => 'error', 'detail' => 'The database could not be checked'];
            $databaseDetail = 'Could not be checked';
            $search = ['label' => 'Full-text search', 'state' => 'error', 'detail' => 'The search index could not be checked'];
        }

        $storageWritable = is_writable(storage_path('app/private')) || (is_dir(storage_path('app/private')) && is_writable(storage_path('app')));
        $queueDriver = (string) config('queue.default');
        $waitingJobs = $queueDriver === 'database' && Schema::hasTable('jobs') ? DB::table('jobs')->count() : null;
        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        // Hosted: the queue and the backups are shared by every customer.
        $hosted = (bool) config('docket.hosted');
        $queue = match ($queueDriver) {
            'sync' => ['label' => 'Fetch queue', 'state' => 'ok', 'detail' => 'Jobs run inline · '.$failedJobs.' failed'],
            'database' => $waitingJobs !== null
                ? ['label' => 'Fetch queue', 'state' => $failedJobs > 0 ? 'error' : 'ok', 'detail' => 'Database queue · '.$waitingJobs.' waiting · '.$failedJobs.' failed']
                : ['label' => 'Fetch queue', 'state' => 'error', 'detail' => 'The queue table is missing'],
            default => ['label' => 'Fetch queue', 'state' => $failedJobs > 0 ? 'error' : 'unknown', 'detail' => ucfirst($queueDriver).' queue · '.$failedJobs.' failed · worker availability is not probed'],
        };
        $lastBackup = DB::table('settings')->where('key', 'system.backup.last_success')->value('value');
        $backupFailed = DB::table('settings')->where('key', 'system.backup.last_failure')->value('value');
        $backup = filled(config('filesystems.disks.offsite.bucket'))
            ? ['label' => 'Off-site backup', 'state' => $lastBackup ? 'ok' : ($backupFailed ? 'error' : 'unknown'), 'detail' => $lastBackup ? 'Last successful backup: '.(string) $lastBackup : ($backupFailed ? 'The last backup attempt failed' : 'No successful backup has been recorded')]
            : ['label' => 'Off-site backup', 'state' => 'unknown', 'detail' => 'Off-site backups are not configured'];
        $screenshotEnabled = (bool) settings('screenshots.enabled');
        $screenshotConfigured = app(CloudflareBrowserRun::class)->configured();
        $screenshots = [
            'label' => 'Screenshot previews',
            'state' => ! $screenshotEnabled ? 'unknown' : ($screenshotConfigured ? 'ok' : 'error'),
            'detail' => ! $screenshotEnabled ? 'Optional feature is disabled' : ($screenshotConfigured ? 'Enabled and configured' : 'Enabled but Cloudflare credentials are missing'),
        ];

        $requirements = app(Installer::class)->requirements();
        $blockingRequirementFailed = collect($requirements)->contains(fn (array $requirement): bool => $requirement['blocking'] && ! $requirement['ok']);
        $checks = [
            $database,
            $search,
            ['label' => 'Article storage', 'state' => $storageWritable ? 'ok' : 'error', 'detail' => $storageWritable ? 'Writable' : 'Not writable'],
            ['label' => 'WebP conversion', 'state' => function_exists('imagewebp') && function_exists('imagecreatefromstring') ? 'ok' : 'unknown', 'detail' => function_exists('imagewebp') ? 'GD WebP support is available' : 'GD WebP support is unavailable; original images will be kept'],
            ...($hosted ? [] : [$queue]),
            ['label' => 'Scheduler', 'state' => $heartbeat->isHealthy() ? 'ok' : 'error', 'detail' => $heartbeat->lastBeat()?->diffForHumans() ?? 'No scheduler heartbeat has been recorded'],
            ...($hosted ? [] : [$backup]),
            $screenshots,
            ['label' => 'PHP', 'state' => version_compare(PHP_VERSION, '8.3.0', '>=') ? 'ok' : 'error', 'detail' => PHP_VERSION],
        ];
        $overallHealthy = ! $blockingRequirementFailed && ! collect($checks)->contains(fn (array $check): bool => $check['state'] === 'error');

        return [
            'problems' => collect($checks)->where('state', 'error')->count() + collect($requirements)->filter(fn (array $requirement): bool => $requirement['blocking'] && ! $requirement['ok'])->count(),
            'overallHealthy' => $overallHealthy,
            'lastChecked' => DisplayDate::local()->format('F j, Y H:i:s T'),
            'details' => [
                ['label' => __(':app version'), 'value' => Docket::VERSION],
                ['label' => 'Laravel version', 'value' => app()->version()],
                ['label' => 'Environment', 'value' => app()->environment()],
                ['label' => 'Date and time', 'value' => DisplayDate::local()->format('F j, Y H:i:s')],
                ['label' => 'Timezone', 'value' => DisplayDate::zone()],
                ['label' => 'Protocol', 'value' => request()->isSecure() ? 'HTTPS' : 'HTTP'],
                ['label' => 'Database engine', 'value' => $databaseDetail],
                ['label' => 'PHP version', 'value' => PHP_VERSION],
                ['label' => 'Web server', 'value' => request()->server('SERVER_SOFTWARE') ?: 'Not reported'],
                ['label' => 'PHP upload / post limits', 'value' => (string) ini_get('upload_max_filesize').' / '.(string) ini_get('post_max_size')],
                ['label' => 'Queue driver', 'value' => ucfirst($queueDriver)],
                ['label' => 'Queue processing', 'value' => $queueDriver === 'sync' ? 'Jobs run inline' : (config('docket.queue.via_scheduler') ? 'Scheduled worker' : 'Dedicated worker expected')],
            ],
            'checks' => $checks,
            'requirements' => array_map(static fn (array $requirement): array => [
                'label' => $requirement['label'],
                'state' => $requirement['ok'] ? 'ok' : ($requirement['blocking'] ? 'error' : 'unknown'),
                'detail' => $requirement['ok'] ? 'Available' : $requirement['hint'],
            ], $requirements),
        ];
    }
}
