<?php

namespace App\Services;

use App\Models\Item;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class InstallationResetter
{
    public function __construct(protected Installer $installer) {}

    public function resetContent(): void
    {
        $this->clearQueuedWork();

        DB::transaction(function (): void {
            $this->deleteLibraryRows();
            $this->resetSequences(['items', 'tags', 'reading_lists', 'saved_views']);
        });

        if (! Storage::disk(Item::DISK)->deleteDirectory('items')) {
            Log::warning('Could not remove all stored article images during a content reset.');
        }

        Artisan::call('queue:restart');
    }

    public function resetInstallation(): string
    {
        $this->clearQueuedWork();
        Artisan::call('queue:restart');
        $token = $this->installer->prepareResetInstallAccess();

        try {
            DB::transaction(function (): void {
                $this->deleteLibraryRows();

                foreach ([
                    'personal_access_tokens',
                    'password_reset_tokens',
                    'sessions',
                    'settings',
                    'users',
                    'cache_locks',
                    'cache',
                ] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->delete();
                    }
                }

                $this->resetSequences(['items', 'tags', 'reading_lists', 'saved_views', 'personal_access_tokens', 'users', 'settings', 'jobs', 'failed_jobs']);
            });
        } catch (\Throwable $exception) {
            $this->installer->cancelResetInstall();

            throw $exception;
        }

        if (! Storage::disk(Item::DISK)->deleteDirectory('items')) {
            Log::warning('Could not remove all stored article images during an installation reset.');
        }

        @unlink((string) config('docket.scheduler.heartbeat_path'));
        $this->installer->finishResetInstall();

        return $token;
    }

    protected function deleteLibraryRows(): void
    {
        if (Schema::hasTable('media_optimization_batches')) {
            DB::table('media_optimization_batch_items')->delete();
            DB::table('media_optimization_batches')->delete();
            DB::table('media_optimization_batches')->insert(['id' => 1]);
        }

        if (Schema::hasTable('items')) {
            DB::table('items')->delete();
        }

        foreach (['tags', 'reading_lists', 'saved_views'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }
    }

    protected function clearQueuedWork(): void
    {
        if (config('queue.default') !== 'sync') {
            $exitCode = Artisan::call('queue:clear', [
                'connection' => config('queue.default'),
                '--force' => true,
            ]);

            if ($exitCode !== 0) {
                throw new \RuntimeException('Docket could not clear the configured queue, so the reset was cancelled.');
            }
        }

        foreach (['job_batches', 'failed_jobs'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }
    }

    /**
     * @param  list<string>  $tables
     */
    protected function resetSequences(array $tables): void
    {
        if (DB::getDriverName() === 'sqlite' && Schema::hasTable('sqlite_sequence')) {
            DB::table('sqlite_sequence')->whereIn('name', $tables)->delete();

            return;
        }

        if (DB::getDriverName() === 'mysql') {
            foreach ($tables as $table) {
                if (Schema::hasTable($table)) {
                    DB::statement('ALTER TABLE '.$table.' AUTO_INCREMENT = 1');
                }
            }
        }
    }
}
