<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Setting;
use App\Services\Export\AutoExports;
use App\Services\Export\Exports;
use App\Services\Export\PdfExports;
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
            $this->resetSequences(['items', 'tags', 'reading_lists', 'saved_views', 'email_captures', 'feeds', 'rules']);
            Setting::query()->whereIn('key', [Exports::KEY, AutoExports::KEY, PdfExports::KEY, ImportStatus::KEY, 'system.feeds.day'])->delete();
        });

        $this->deleteWorkingFiles();

        if (! Storage::disk(Item::disk())->deleteDirectory('items')) {
            Log::warning('Could not remove all stored article images during a content reset.');
        }

        $this->restartWorker();
    }

    public function resetInstallation(): string
    {
        $this->clearQueuedWork();
        $this->restartWorker();
        $token = $this->installer->prepareResetInstallAccess();

        try {
            DB::transaction(function (): void {
                $this->deleteLibraryRows();

                foreach ([
                    'extension_codes',
                    'passkeys',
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

                $this->resetSequences(['items', 'tags', 'reading_lists', 'saved_views', 'email_captures', 'feeds', 'rules', 'personal_access_tokens', 'users', 'settings', 'jobs', 'failed_jobs']);
            });
        } catch (\Throwable $exception) {
            $this->installer->cancelResetInstall();

            throw $exception;
        }

        if (! Storage::disk(Item::disk())->deleteDirectory('items')) {
            Log::warning('Could not remove all stored article images during an installation reset.');
        }

        $this->deleteWorkingFiles();
        @unlink((string) config('docket.scheduler.heartbeat_path'));
        $this->installer->finishResetInstall();

        return $token;
    }

    /**
     * Exports and uploads are copies of the library.
     *
     * @since 0.23.0
     */
    protected function deleteWorkingFiles(): void
    {
        foreach ([Exports::ROOT, AutoExports::KEPT_IN, 'imports'] as $folder) {
            Storage::disk('local')->deleteDirectory($folder);
        }
    }

    /**
     * Restart the queue worker, unless other libraries share it.
     *
     * @since 0.22.0
     */
    protected function restartWorker(): void
    {
        if (app(Libraries::class)->current() === null) {
            Artisan::call('queue:restart');
        }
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

        // Captures hold received mail, and their hashes block redelivery.
        foreach (['tags', 'reading_lists', 'saved_views', 'email_captures', 'feeds', 'rules'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }
    }

    protected function clearQueuedWork(): void
    {
        // A library shares its queue, so clearing it would drop other libraries' jobs.
        $shared = app(Libraries::class)->current() !== null;

        if ($shared) {
            Setting::query()->where('key', ImportStatus::KEY)->delete();
        }

        if (! $shared && config('queue.default') !== 'sync') {
            $exitCode = Artisan::call('queue:clear', [
                'connection' => config('queue.default'),
                '--force' => true,
            ]);

            if ($exitCode !== 0) {
                throw new \RuntimeException(__(':app could not clear the configured queue, so the reset was canceled.'));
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
