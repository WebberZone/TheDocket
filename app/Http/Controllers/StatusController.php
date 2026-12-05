<?php

namespace App\Http\Controllers;

use App\Services\SchedulerHeartbeat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class StatusController extends Controller
{
    public function __invoke(SchedulerHeartbeat $heartbeat): View
    {
        $database = ['label' => 'Database', 'state' => 'ok', 'detail' => 'Connected'];
        $search = ['label' => 'Full-text search', 'state' => 'unknown', 'detail' => 'Not checked'];

        try {
            DB::select('select 1');
            $search['state'] = DB::getDriverName() === 'sqlite' ? 'ok' : 'unknown';
            $search['detail'] = DB::getDriverName() === 'sqlite' ? 'SQLite FTS5 is available' : 'Search is provided by the configured database';
            if (DB::getDriverName() === 'sqlite') {
                DB::select('select count(*) from items_fts');
            }
        } catch (\Throwable) {
            $database = ['label' => 'Database', 'state' => 'error', 'detail' => 'The database could not be checked'];
            $search = ['label' => 'Full-text search', 'state' => 'error', 'detail' => 'The search index could not be checked'];
        }

        $storageWritable = is_writable(storage_path('app/private')) || (is_dir(storage_path('app/private')) && is_writable(storage_path('app')));
        $queue = match (config('queue.default')) {
            'sync' => ['label' => 'Fetch queue', 'state' => 'ok', 'detail' => 'Jobs run inline'],
            'database' => Schema::hasTable('jobs')
                ? ['label' => 'Fetch queue', 'state' => 'ok', 'detail' => DB::table('jobs')->count().' jobs waiting']
                : ['label' => 'Fetch queue', 'state' => 'error', 'detail' => 'The queue table is missing'],
            default => ['label' => 'Fetch queue', 'state' => 'unknown', 'detail' => 'Queue backend configured; worker availability is not probed'],
        };
        $lastBackup = DB::table('settings')->where('key', 'system.backup.last_success')->value('value');
        $backupFailed = DB::table('settings')->where('key', 'system.backup.last_failure')->value('value');
        $backup = filled(config('filesystems.disks.offsite.bucket'))
            ? ['label' => 'Off-site backup', 'state' => $lastBackup ? 'ok' : ($backupFailed ? 'error' : 'unknown'), 'detail' => $lastBackup ? 'Last successful backup: '.(string) $lastBackup : ($backupFailed ? 'The last backup attempt failed' : 'No successful backup has been recorded')]
            : ['label' => 'Off-site backup', 'state' => 'unknown', 'detail' => 'Off-site backups are not configured'];

        return view('status', [
            'checks' => [
                $database,
                $search,
                ['label' => 'Article storage', 'state' => $storageWritable ? 'ok' : 'error', 'detail' => $storageWritable ? 'Writable' : 'Not writable'],
                ['label' => 'WebP conversion', 'state' => function_exists('imagewebp') && function_exists('imagecreatefromstring') ? 'ok' : 'unknown', 'detail' => function_exists('imagewebp') ? 'GD WebP support is available' : 'GD WebP support is unavailable; original images will be kept'],
                $queue,
                ['label' => 'Scheduler', 'state' => $heartbeat->isHealthy() ? 'ok' : 'error', 'detail' => $heartbeat->lastBeat()?->diffForHumans() ?? 'No scheduler heartbeat has been recorded'],
                $backup,
                ['label' => 'PHP', 'state' => version_compare(PHP_VERSION, '8.3.0', '>=') ? 'ok' : 'error', 'detail' => PHP_VERSION],
            ],
        ]);
    }
}
