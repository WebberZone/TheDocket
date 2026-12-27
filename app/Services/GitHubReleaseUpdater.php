<?php

namespace App\Services;

use App\Services\Addons\AddonManager;
use App\Support\Docket;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Database\Connection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

class GitHubReleaseUpdater
{
    public const LOCK_KEY = 'docket.release-update';

    public const NOTICE_KEY = 'docket.release-update.notice';

    private const API = 'https://api.github.com/repos/WebberZone/TheDocket/releases/latest';

    private const RELEASES_API = 'https://api.github.com/repos/WebberZone/TheDocket/releases';

    private const HISTORY_PER_PAGE = 100;

    private const MAX_HISTORY_PAGES = 3;

    private const MAX_INCLUDED_RELEASES = 40;

    private const MAX_NOTES_CHARS = 20_000;

    private const MAX_ARCHIVE_BYTES = 80_000_000;

    private const MAX_UNCOMPRESSED_BYTES = 300_000_000;

    private const MAX_ENTRIES = 20_000;

    public function __construct(private readonly ?string $rootPath = null) {}

    public function supported(): bool
    {
        return ! file_exists($this->root().'/.git')
            && is_file($this->root().'/public/index.php')
            && is_writable($this->root())
            && extension_loaded('zip');
    }

    /** @return array{current: string, latest: string, available: bool, current_is_newer: bool, name: string, notes: string, published_at: string, download_size: int} */
    public function check(): array
    {
        if (! $this->supported()) {
            throw new RuntimeException('In-app updates are available only for writable release ZIP installations.');
        }

        $release = Cache::remember('docket.release-update.latest', now()->addMinutes(10), fn (): array => $this->fetchLatest());
        $this->rememberNotice($release);

        return $release;
    }

    /**
     * Ask GitHub now, ignoring the short cache, and remember the answer for the update notice.
     *
     * @since 0.21.1
     *
     * @return array{current: string, latest: string, available: bool, current_is_newer: bool, name: string, notes: string, published_at: string, download_size: int}
     */
    public function refresh(): array
    {
        Cache::forget('docket.release-update.latest');

        return $this->check();
    }

    /**
     * The newer stable version found by the last check, or null when Docket is up to date.
     *
     * @since 0.21.1
     */
    public function availableVersion(): ?string
    {
        $version = Cache::get(self::NOTICE_KEY);

        return is_string($version) && version_compare($version, Docket::VERSION, '>') ? $version : null;
    }

    /**
     * @param  array{available: bool, latest: string}  $release
     */
    private function rememberNotice(array $release): void
    {
        if ($release['available']) {
            Cache::put(self::NOTICE_KEY, $release['latest'], now()->addDays(8));
        } else {
            Cache::forget(self::NOTICE_KEY);
        }
    }

    /**
     * Stable release notes strictly newer than the installed version and no
     * newer than the selected latest stable release. Failures throw so the
     * caller can fall back to the latest notes; they never affect installation.
     *
     * @return array{releases: list<array{version: string, published_at: string, notes: string}>, incomplete: bool}
     */
    public function history(string $latestVersion, ?string $installedVersion = null): array
    {
        $installed = $installedVersion ?? Docket::VERSION;
        if (! preg_match('/^\d+\.\d+\.\d+$/', $installed) || ! preg_match('/^\d+\.\d+\.\d+$/', $latestVersion)) {
            throw new RuntimeException('Release history could not be loaded. Showing the latest release notes instead.');
        }

        if (version_compare($latestVersion, $installed, '<=')) {
            return ['releases' => [], 'incomplete' => false];
        }

        $key = 'docket.release-update.history.'.$installed.'.'.$latestVersion;

        return Cache::remember($key, now()->addMinutes(10), fn (): array => $this->fetchHistory($installed, $latestVersion));
    }

    /** @return array{current: string, latest: string, available: bool, current_is_newer: bool, name: string, notes: string, published_at: string, download_size: int} */
    private function fetchLatest(): array
    {
        $response = Http::acceptJson()
            ->withUserAgent('Docket/'.Docket::VERSION)
            ->timeout(15)
            ->get(self::API);

        if (! $response->successful()) {
            throw new RuntimeException('GitHub could not be reached to check for a release.');
        }

        $release = $response->json();
        $tag = is_array($release) ? ($release['tag_name'] ?? null) : null;
        if (! is_string($tag) || ! preg_match('/^v(\d+\.\d+\.\d+)$/', $tag, $matches)
            || ($release['draft'] ?? true) || ($release['prerelease'] ?? true)) {
            throw new RuntimeException('GitHub did not return a stable Docket release.');
        }

        $version = $matches[1];
        $available = version_compare($version, Docket::VERSION, '>');
        if (! $available) {
            return [
                'current' => Docket::VERSION,
                'latest' => $version,
                'available' => false,
                'current_is_newer' => version_compare(Docket::VERSION, $version, '>'),
                'name' => is_string($release['name'] ?? null) ? $release['name'] : $tag,
                'notes' => is_string($release['body'] ?? null) ? mb_substr($release['body'], 0, 20_000) : '',
                'published_at' => is_string($release['published_at'] ?? null) ? $release['published_at'] : '',
                'download_size' => 0,
            ];
        }

        $assets = collect($release['assets'] ?? [])->keyBy('name');
        $archiveName = 'docket-'.$version.'.zip';
        $checksumName = $archiveName.'.sha256';
        $archive = $assets->get($archiveName);
        $checksum = $assets->get($checksumName);

        if (! is_array($archive) || ! is_array($checksum)
            || ! $this->isOfficialAsset($archive, $tag, $archiveName)
            || ! $this->isOfficialAsset($checksum, $tag, $checksumName)
            || ! is_int($archive['size'] ?? null)
            || $archive['size'] < 1 || $archive['size'] > self::MAX_ARCHIVE_BYTES) {
            throw new RuntimeException('This release is missing a valid Docket archive and checksum.');
        }

        return [
            'current' => Docket::VERSION,
            'latest' => $version,
            'available' => true,
            'current_is_newer' => false,
            'name' => is_string($release['name'] ?? null) ? $release['name'] : $tag,
            'notes' => is_string($release['body'] ?? null) ? mb_substr($release['body'], 0, 20_000) : '',
            'published_at' => is_string($release['published_at'] ?? null) ? $release['published_at'] : '',
            'download_size' => $archive['size'],
        ];
    }

    /**
     * Install a release from start to finish in this process, running the
     * migrations and health check as PHP subprocesses. For the console;
     * the web screen uses prepare() and resume() as two requests instead.
     */
    public function install(string $version, ?UpdateProgress $progress = null): void
    {
        $state = $this->stage($version, $progress);
        $this->complete($state, $progress, false);
    }

    /**
     * First half of an update from the web: everything up to the file swap.
     * Docket stays in maintenance mode and the next request, a fresh worker
     * running the new code, calls resume().
     *
     * @since 0.21.1
     */
    public function prepare(string $version, UpdateProgress $progress): void
    {
        $this->stage($version, $progress, true);
    }

    /**
     * Second half: migrate and check the new code in this process, then
     * leave maintenance mode. Needs no PHP binary.
     *
     * @since 0.21.1
     */
    public function resume(UpdateProgress $progress, bool $inProcess = true): void
    {
        $state = $this->pending();
        if ($state === null) {
            throw new RuntimeException('There is no half-finished update to complete.');
        }

        $this->complete($state, $progress, $inProcess);
    }

    /**
     * Everything up to the file swap, undone if any of it fails. With $handOff
     * that includes recording the update for the request that finishes it.
     *
     * @return array<string, mixed>
     */
    private function stage(string $version, ?UpdateProgress $progress, bool $handOff = false): array
    {
        $lock = Cache::lock(self::LOCK_KEY, 900);
        if (! $lock->get()) {
            throw new RuntimeException('Another Docket update is already running.');
        }

        $state = [
            'version' => $version,
            'from' => Docket::VERSION,
            'work' => storage_path('app/updates'),
            'stage' => null,
            'archive' => null,
            'checksum' => null,
            'code_backup' => null,
            'db_backup' => null,
            'maintenance' => false,
            'files_changed' => false,
            'db_may_change' => false,
        ];
        $root = $this->root();
        $work = $state['work'];

        try {
            @set_time_limit(0);
            ignore_user_abort(true);
            $progress?->step('check');
            $release = $this->check();
            if (! $release['available'] || $release['latest'] !== $version) {
                throw new RuntimeException('The selected release is no longer the latest stable update.');
            }

            app(AddonManager::class)->assertDocketCompatible($version, $root.'/addons');
            $this->preflight($release['download_size']);
            if (config('database.default') !== 'sqlite') {
                throw new RuntimeException('The updater currently supports SQLite installations only. Use the manual update steps for this database configuration.');
            }

            if (! is_dir($work) && ! mkdir($work, 0700, true) && ! is_dir($work)) {
                throw new RuntimeException('Docket could not create a private update staging directory.');
            }

            $progress?->step('download');
            $archiveName = 'docket-'.$version.'.zip';
            $tag = 'v'.$version;
            $assets = $this->assetsFor($tag, $archiveName);
            $state['archive'] = $work.'/'.$archiveName;
            $state['checksum'] = $state['archive'].'.sha256';
            $this->download($assets['checksum'], $state['checksum'], 4096);
            $this->download($assets['archive'], $state['archive'], self::MAX_ARCHIVE_BYTES);
            $progress?->step('verify');
            $this->verifyChecksum($state['archive'], $state['checksum'], $archiveName);
            $archiveSize = $this->archiveSize($state['archive']);
            $this->preflightStaging($archiveSize['total'], $archiveSize['largest']);

            $progress?->step('extract');
            $state['stage'] = $work.'/stage-'.$version;
            $this->removeTree($state['stage']);
            $this->extractSafely($state['archive'], $state['stage'], $version);
            $this->preflightTargets($state['stage'], $root);
            $progress?->step('backup');
            $entered = Artisan::call('down', ['--retry' => 60, '--render' => 'maintenance']) === 0;
            // A failed "down" may already have taken the site down.
            $state['maintenance'] = $entered || app()->isDownForMaintenance();
            if (! $entered) {
                throw new RuntimeException('Docket could not enter maintenance mode, so no files were changed.');
            }
            DB::disconnect();
            $state['db_backup'] = $this->backupDatabase($work);
            $state['code_backup'] = $work.'/code-before-'.Docket::VERSION.'-'.now()->format('YmdHis').'.zip';
            $this->backupCode($root, $state['code_backup']);
            $state['files_changed'] = true;
            $progress?->step('apply');
            $this->applyFiles($state['stage'], $root);
            DB::purge();
            if (function_exists('opcache_reset')) {
                opcache_reset();
            }

            // Stale route and config caches must not reach the new code's first request.
            if (Artisan::call('clear-compiled') !== 0 || Artisan::call('optimize:clear') !== 0) {
                throw new RuntimeException('Docket could not clear the previous caches.');
            }
            // Nothing has touched the database yet, so a failed hand-off leaves it alone.
            $ready = ['db_may_change' => true] + $state;
            if ($handOff) {
                $this->savePending($ready);
                // The next request may start as soon as the run is marked prepared.
                $lock->release();
                $progress?->prepared();
            }
            $state = $ready;
        } catch (Throwable $exception) {
            $this->rollBack($state, $progress, $exception);
        } finally {
            $lock->release();
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function complete(array $state, ?UpdateProgress $progress, bool $inProcess): void
    {
        $lock = Cache::lock(self::LOCK_KEY, 900);
        if (! $lock->get()) {
            throw new RuntimeException('Another Docket update is already running.');
        }

        try {
            @set_time_limit(0);
            ignore_user_abort(true);
            $progress?->step('migrate');
            if ($inProcess) {
                $this->artisanOrFail('migrate', ['--force' => true], 'Database migrations failed');
                $progress?->step('health');
                $this->artisanOrFail('route:list', ['--json' => true], 'The updated application failed its health check');
            } else {
                $php = app(Installer::class)->cliPhp();
                $this->runCommand([$php, 'artisan', 'migrate', '--force'], $this->root(), 600, 'Database migrations failed');
                $progress?->step('health');
                $this->runCommand([$php, 'artisan', 'route:list', '--json'], $this->root(), 60, 'The updated application failed its health check');
            }

            $progress?->step('finish');
            if (Artisan::call('queue:restart') !== 0) {
                throw new RuntimeException('Docket could not restart its queue worker after updating.');
            }
            if (Artisan::call('up') !== 0) {
                throw new RuntimeException('Docket could not leave maintenance mode after updating.');
            }
            $state['maintenance'] = false;
            Cache::forget('docket.release-update.latest');
            $this->cleanupSuccessfulUpdate($state['work'], $state['archive'], $state['checksum'], $state['stage']);
            $this->clearPending();
            $progress?->succeed();
        } catch (Throwable $exception) {
            $this->rollBack($state, $progress, $exception);
        } finally {
            $lock->release();
        }
    }

    /**
     * Put the previous version back, record the failure with its full trace
     * and rethrow. Does nothing to the files when none had been changed.
     *
     * @param  array<string, mixed>  $state
     */
    private function rollBack(array $state, ?UpdateProgress $progress, Throwable $exception): never
    {
        Log::error('Docket update failed.', [
            'version' => $state['version'],
            'step' => $progress?->read()['step'] ?? null,
            'exception' => $exception,
        ]);

        $rollback = null;

        if ($state['maintenance']) {
            try {
                if ($state['files_changed'] && is_string($state['code_backup']) && is_string($state['stage']) && is_file($state['code_backup'])) {
                    $this->restoreCode($state['code_backup'], $state['stage'], $this->root());
                }
                if ($state['db_may_change'] && is_string($state['db_backup']) && is_file($state['db_backup'])) {
                    $this->restoreDatabase($state['db_backup']);
                }
                if (function_exists('opcache_reset')) {
                    opcache_reset();
                }
                // Workers still hold connections to the replaced files.
                Artisan::call('queue:restart');
                if (Artisan::call('optimize:clear') !== 0 || Artisan::call('up') !== 0) {
                    throw new RuntimeException('The previous version could not be restored to service.');
                }
                $rollback = 'restored';
            } catch (Throwable $restoreError) {
                Log::critical('Docket update rollback failed.', ['exception' => $restoreError]);
                $incomplete = new RuntimeException('The update failed and automatic rollback was incomplete. Docket has been left in maintenance mode. Restore the code archive and SQLite backup from storage/app/updates.', 0, $restoreError);
                $this->clearPending();
                $progress?->fail($incomplete->getMessage(), 'incomplete');
                throw $incomplete;
            }
        }

        $this->clearPending();
        $progress?->fail($exception->getMessage(), $rollback);

        throw $exception;
    }

    /** @param array<string, mixed> $params */
    private function artisanOrFail(string $command, array $params, string $failure): void
    {
        if (Artisan::call($command, $params) !== 0) {
            throw new RuntimeException($failure.': '.mb_substr(trim(Artisan::output()), 0, 2000));
        }
    }

    private function pendingPath(): string
    {
        return storage_path('app/updates/pending.json');
    }

    /** @param array<string, mixed> $state */
    private function savePending(array $state): void
    {
        $path = $this->pendingPath();
        if (@file_put_contents($path, json_encode($state, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Docket could not record where the update stands.');
        }
        @chmod($path, 0600);
    }

    /** @return array<string, mixed>|null */
    private function pending(): ?array
    {
        $contents = @file_get_contents($this->pendingPath());
        $state = $contents === false ? null : json_decode($contents, true);

        return is_array($state) && is_string($state['version'] ?? null) && is_string($state['work'] ?? null) ? $state : null;
    }

    private function clearPending(): void
    {
        @unlink($this->pendingPath());
    }

    /** @return array{archive: array<string, mixed>, checksum: array<string, mixed>} */
    private function assetsFor(string $tag, string $archiveName): array
    {
        $response = Http::acceptJson()->timeout(15)->get(self::API);
        if (! $response->successful()) {
            throw new RuntimeException('GitHub could not be reached to prepare the update.');
        }

        $assets = collect($response->json('assets', []))->keyBy('name');
        $archive = $assets->get($archiveName);
        $checksum = $assets->get($archiveName.'.sha256');
        if (! is_array($archive) || ! is_array($checksum)
            || ! $this->isOfficialAsset($archive, $tag, $archiveName)
            || ! $this->isOfficialAsset($checksum, $tag, $archiveName.'.sha256')) {
            throw new RuntimeException('The release assets could not be verified.');
        }

        return ['archive' => $archive, 'checksum' => $checksum];
    }

    /** @param array<string, mixed> $asset */
    private function isOfficialAsset(array $asset, string $tag, string $name): bool
    {
        return ($asset['name'] ?? null) === $name
            && ($asset['state'] ?? 'uploaded') === 'uploaded'
            && ($asset['browser_download_url'] ?? null) === 'https://github.com/WebberZone/TheDocket/releases/download/'.$tag.'/'.$name;
    }

    /** @param array<string, mixed> $asset */
    private function download(array $asset, string $destination, int $maxBytes): void
    {
        if (! is_string($asset['browser_download_url'] ?? null)
            || ! str_starts_with($asset['browser_download_url'], 'https://github.com/WebberZone/TheDocket/releases/download/')) {
            throw new RuntimeException('GitHub returned an unexpected asset URL.');
        }

        $response = Http::withOptions([
            'stream' => true,
            'allow_redirects' => [
                'max' => 3,
                'protocols' => ['https'],
                'on_redirect' => static function (RequestInterface $request, ResponseInterface $response, UriInterface $uri): void {
                    if (! in_array(parse_url((string) $uri, PHP_URL_HOST), ['github.com', 'release-assets.githubusercontent.com'], true)) {
                        throw new RuntimeException('GitHub redirected the update to an unexpected host.');
                    }
                },
            ],
        ])
            ->timeout(120)
            ->get($asset['browser_download_url']);

        if (! $response->successful()) {
            throw new RuntimeException('The update asset could not be downloaded safely.');
        }

        $body = $response->toPsrResponse()->getBody();
        $contentLength = trim((string) $response->header('Content-Length'));
        if (ctype_digit($contentLength) && (int) $contentLength > $maxBytes) {
            throw new RuntimeException('The update asset exceeds the allowed download size.');
        }

        $output = fopen($destination, 'wb');
        if ($output === false) {
            throw new RuntimeException('Docket could not write the update asset to its private staging directory.');
        }

        try {
            $downloaded = 0;
            while (! $body->eof()) {
                $chunk = $body->read(min(8192, $maxBytes - $downloaded + 1));
                if ($chunk === '') {
                    throw new RuntimeException('The update asset download was incomplete.');
                }
                if ($downloaded + strlen($chunk) > $maxBytes) {
                    throw new RuntimeException('The update asset exceeds the allowed download size.');
                }

                $written = 0;
                while ($written < strlen($chunk)) {
                    $count = fwrite($output, substr($chunk, $written));
                    if ($count === false || $count === 0) {
                        throw new RuntimeException('Docket could not write the update asset to its private staging directory.');
                    }
                    $written += $count;
                }
                $downloaded += $written;
            }
        } catch (Throwable $exception) {
            fclose($output);
            @unlink($destination);
            throw $exception;
        }
        fclose($output);

        if ($downloaded === 0) {
            @unlink($destination);
            throw new RuntimeException('GitHub returned an empty update asset.');
        }
    }

    private function verifyChecksum(string $archive, string $checksumFile, string $archiveName): void
    {
        $contents = trim((string) file_get_contents($checksumFile));
        if (! preg_match('/^([a-f0-9]{64})\s+\*?'.preg_quote($archiveName, '/').'$/i', $contents, $matches)
            || ! hash_equals(strtolower($matches[1]), hash_file('sha256', $archive))) {
            throw new RuntimeException('The release checksum did not match. No files were changed.');
        }
    }

    private function preflight(int $archiveBytes): void
    {
        if (! is_writable($this->root()) || ! is_writable(storage_path()) || ! is_writable(dirname($this->databaseFile()))) {
            throw new RuntimeException('The application, storage and database directories must be writable by PHP. No permissions were changed.');
        }

        $freeRoot = disk_free_space($this->root());
        $freeStorage = disk_free_space(storage_path());
        if ($freeRoot === false || $freeStorage === false
            || $freeRoot < ($archiveBytes * 4) || $freeStorage < ($archiveBytes * 4)) {
            throw new RuntimeException('There is not enough free disk space for staging and rollback files.');
        }
    }

    /** @return array{total: int, largest: int} */
    private function archiveSize(string $archivePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true || $zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException('The downloaded release is not a valid Docket ZIP.');
        }

        $total = 0;
        $largest = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size = (int) ($zip->statIndex($i)['size'] ?? 0);
            $total += $size;
            $largest = max($largest, $size);
            if ($total > self::MAX_UNCOMPRESSED_BYTES) {
                $zip->close();
                throw new RuntimeException('The release expands beyond the allowed size.');
            }
        }
        $zip->close();

        return ['total' => $total, 'largest' => $largest];
    }

    private function preflightStaging(int $releaseBytes, int $largestFileBytes): void
    {
        $storageFree = disk_free_space(storage_path());
        $rootFree = disk_free_space($this->root());
        $needed = $releaseBytes + $this->codeSize($this->root()) + (int) (filesize($this->databaseFile()) ?: 0) + 16_000_000;
        if ($storageFree === false || $rootFree === false || $storageFree < $needed
            || $rootFree < ($largestFileBytes + 16_000_000)) {
            throw new RuntimeException('There is not enough free disk space to stage the release and create rollback backups.');
        }
    }

    private function codeSize(string $root): int
    {
        $size = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $entry) {
            if (! $entry->isFile() || $entry->isLink()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($root) + 1));
            if (! $this->isPersistentPath($relative) && ! str_starts_with($relative, '.git/')) {
                $size += $entry->getSize();
            }
        }

        return $size;
    }

    /** @param list<string> $command */
    private function runCommand(array $command, string $workingDirectory, int $timeout, string $failure): void
    {
        if (trim((string) ($command[0] ?? '')) === '') {
            throw new RuntimeException($failure.': Docket could not find a PHP command-line binary. Set DOCKET_PHP_BINARY in .env to its full path, or update from the console with "php artisan docket:update".');
        }

        $process = new Process($command, $workingDirectory);
        $process->setTimeout($timeout);
        $process->run();

        if (! $process->isSuccessful()) {
            $output = trim($process->getErrorOutput().$process->getOutput());
            throw new RuntimeException($failure.': '.mb_substr($output, 0, 2000));
        }
    }

    private function backupDatabase(string $work): string
    {
        $database = $this->databaseFile();
        if (! is_file($database)) {
            throw new RuntimeException('The SQLite database file could not be located for backup.');
        }

        $backup = $work.'/database-before-'.now()->format('YmdHis').'.sqlite';
        DB::reconnect();
        $pdo = DB::connection()->getPdo();
        $pdo->exec('PRAGMA wal_checkpoint(FULL)');
        if ($pdo->exec('VACUUM INTO '.$pdo->quote($backup)) === false) {
            throw new RuntimeException('The SQLite database backup could not be created.');
        }
        DB::disconnect();

        return $backup;
    }

    /**
     * Put the pre-update database back. The database runs in WAL mode, so
     * the write-ahead log is first checkpointed and truncated: copying the
     * backup over the main file while the log still held newer frames would
     * let SQLite replay them onto the restored copy. If another connection
     * keeps the checkpoint from finishing, the restore stops rather than
     * risk that. The backup is copied beside the database and renamed into
     * place, so the swap is atomic.
     */
    private function restoreDatabase(string $backup): void
    {
        $database = $this->databaseFile();

        $this->closeCacheConnections();
        DB::purge();
        try {
            $checkpoint = DB::connection()->getPdo()->query('PRAGMA wal_checkpoint(TRUNCATE)');
            $busy = $checkpoint === false ? 1 : (int) $checkpoint->fetchColumn();
        } finally {
            DB::purge();
        }

        if ($busy !== 0) {
            throw new RuntimeException('The SQLite write-ahead log could not be emptied, so the database backup was not restored.');
        }

        $incoming = $database.'.restore';
        if (! copy($backup, $incoming) || ! rename($incoming, $database)) {
            @unlink($incoming);
            throw new RuntimeException('The SQLite database backup could not be restored.');
        }

        // The backup was taken while the update was locked.
        if (Cache::getStore() instanceof DatabaseStore) {
            Cache::lock(self::LOCK_KEY)->forceRelease();
        }
    }

    /**
     * The cache and the update lock keep a connection of their own, which
     * would go on writing to the replaced file. They reconnect when next used.
     *
     * @since 0.22.0
     */
    private function closeCacheConnections(): void
    {
        $store = Cache::getStore();

        foreach ($store instanceof DatabaseStore ? [$store->getConnection(), $store->getLockConnection()] : [] as $connection) {
            if ($connection instanceof Connection) {
                $connection->disconnect();
            }
        }
    }

    private function backupCode(string $root, string $destination): void
    {
        $zip = new ZipArchive();
        if ($zip->open($destination, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The code rollback archive could not be created.');
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $entry) {
            $path = str_replace('\\', '/', substr($entry->getPathname(), strlen($root) + 1));
            if ($this->isPersistentPath($path) || str_starts_with($path, 'storage/app/updates/')) {
                continue;
            }
            if ($entry->isLink()) {
                continue;
            }
            if ($entry->isDir()) {
                $zip->addEmptyDir($path);
            } elseif ($entry->isFile()) {
                $zip->addFile($entry->getPathname(), $path);
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException('The code rollback archive could not be completed.');
        }
    }

    private function extractSafely(string $archivePath, string $stage, string $version): void
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true || $zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException('The downloaded release is not a valid Docket ZIP.');
        }

        $total = 0;
        $root = 'docket-'.$version.'/';
        if (! mkdir($stage, 0700, true) && ! is_dir($stage)) {
            $zip->close();
            throw new RuntimeException('The release could not be staged.');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = $stat['name'] ?? '';
            if ($name === $root) {
                continue;
            }
            if (! str_starts_with($name, $root)
                || str_contains($name, '\\') || str_contains($name, "\0")
                || preg_match('#(^|/)\.\.?(/|$)#', $name)
                || str_starts_with($name, '/')) {
                $zip->close();
                throw new RuntimeException('The release contains an unsafe archive path.');
            }

            $relative = substr($name, strlen($root));
            $environmentFile = preg_match('#(?:^|/)\.env(?:\.[^/]+)?(?:/|$)#', $relative) === 1;
            $allowedEnvironmentTemplate = $relative === '.env.example';
            if ($relative === '' || ($environmentFile && ! $allowedEnvironmentTemplate)
                || preg_match('#(?:^|/)\.git(?:/|$)|^(?:tests|tools|services)(?:/|$)#', $relative)) {
                $zip->close();
                throw new RuntimeException('The release contains files that must not be installed.');
            }
            if ($this->isPersistentPath($relative)) {
                continue;
            }

            $mode = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX) {
                $mode = ($attributes >> 16) & 0170000;
            }
            if ($mode === 0120000) {
                $zip->close();
                throw new RuntimeException('The release contains a symbolic link.');
            }

            $total += (int) ($stat['size'] ?? 0);
            if ($total > self::MAX_UNCOMPRESSED_BYTES) {
                $zip->close();
                throw new RuntimeException('The release expands beyond the allowed size.');
            }

            $target = $stage.'/'.$relative;
            if (str_ends_with($name, '/')) {
                if (! is_dir($target) && ! mkdir($target, 0700, true) && ! is_dir($target)) {
                    $zip->close();
                    throw new RuntimeException('The release directory could not be staged.');
                }

                continue;
            }

            if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0700, true) && ! is_dir(dirname($target))) {
                $zip->close();
                throw new RuntimeException('The release directory could not be staged.');
            }

            $input = $zip->getStream($name);
            $output = fopen($target, 'wb');
            if ($input === false || $output === false) {
                if (is_resource($input)) {
                    fclose($input);
                }
                if (is_resource($output)) {
                    fclose($output);
                }
                $zip->close();
                throw new RuntimeException('A release file could not be staged.');
            }
            stream_copy_to_stream($input, $output);
            fclose($input);
            fclose($output);
            chmod($target, 0644);
        }

        $zip->close();
        $versionFile = $stage.'/app/Support/Docket.php';
        if (! is_file($versionFile) || ! str_contains((string) file_get_contents($versionFile), "public const VERSION = '".$version."';")) {
            throw new RuntimeException('The staged archive does not contain the selected Docket version.');
        }
    }

    private function applyFiles(string $stage, string $root): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($stage, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $entry) {
            $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($stage) + 1));
            if ($this->isPersistentPath($relative)) {
                continue;
            }

            $target = $root.'/'.$relative;
            if ($entry->isDir()) {
                if (! is_dir($target) && ! mkdir($target, 0755, true) && ! is_dir($target)) {
                    throw new RuntimeException('Docket could not create an application directory.');
                }

                continue;
            }

            if (! $this->safeParents($root, $relative)
                || (! is_writable(dirname($target)) && ! is_writable(dirname(dirname($target))))) {
                throw new RuntimeException('PHP cannot write the application file: '.$relative);
            }

            $temporary = tempnam(dirname($target), '.docket-update-');
            if ($temporary === false || ! copy($entry->getPathname(), $temporary) || ! rename($temporary, $target)) {
                if (is_string($temporary)) {
                    @unlink($temporary);
                }
                throw new RuntimeException('PHP could not replace the application file: '.$relative);
            }
            chmod($target, 0644);
        }
    }

    private function restoreCode(string $backup, string $stage, string $root): void
    {
        $zip = new ZipArchive();
        if ($zip->open($backup) !== true) {
            throw new RuntimeException('The rollback archive could not be opened.');
        }

        $previousFiles = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! is_string($name) || $name === '' || str_starts_with($name, '/')
                || str_contains($name, '\\') || preg_match('#(^|/)\.\.?(/|$)#', $name)
                || $this->isPersistentPath($name)) {
                continue;
            }

            $previousFiles[$name] = true;
            $target = $root.'/'.$name;
            if (str_ends_with($name, '/')) {
                if (! is_dir($target)) {
                    @mkdir($target, 0755, true);
                }

                continue;
            }

            if (! is_dir(dirname($target))) {
                @mkdir(dirname($target), 0755, true);
            }
            if (! $this->safeParents($root, $name)) {
                $zip->close();
                throw new RuntimeException('The rollback path contains a symbolic link.');
            }
            $input = $zip->getStream($name);
            $output = fopen($target, 'wb');
            if ($input !== false && $output !== false) {
                stream_copy_to_stream($input, $output);
                fclose($input);
                fclose($output);
            }
            if (is_resource($input)) {
                fclose($input);
            }
        }
        $zip->close();

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($stage, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            if (! $entry->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($stage) + 1));
            if (! isset($previousFiles[$relative]) && ! $this->isPersistentPath($relative)) {
                @unlink($root.'/'.$relative);
            }
        }
    }

    private function isPersistentPath(string $path): bool
    {
        return $path === '.env'
            || str_starts_with($path, '.env/')
            || $path === 'addons'
            || str_starts_with($path, 'addons/')
            || $path === 'storage'
            || str_starts_with($path, 'storage/')
            || in_array($path, ['database/database.sqlite', 'database/database.sqlite-wal', 'database/database.sqlite-shm'], true)
            || $path === 'bootstrap/cache'
            || str_starts_with($path, 'bootstrap/cache/')
            || $path === 'public/storage'
            || str_starts_with($path, 'public/storage/');
    }

    private function databaseFile(): string
    {
        $configured = (string) config('database.connections.sqlite.database');

        return str_starts_with($configured, DIRECTORY_SEPARATOR) ? $configured : $this->root().'/'.$configured;
    }

    private function root(): string
    {
        return rtrim($this->rootPath ?? base_path(), DIRECTORY_SEPARATOR);
    }

    private function preflightTargets(string $stage, string $root): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($stage, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $entry) {
            if (! $entry->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($stage) + 1));
            if ($this->isPersistentPath($relative)) {
                continue;
            }
            $directory = dirname($root.'/'.$relative);
            while (! is_dir($directory) && dirname($directory) !== $directory) {
                $directory = dirname($directory);
            }
            if (! is_dir($directory) || ! is_writable($directory) || ! $this->safeParents($root, $relative)) {
                throw new RuntimeException('PHP cannot write the application directory for: '.$relative);
            }
        }
    }

    private function safeParents(string $root, string $relative): bool
    {
        $current = $root;
        $parts = explode('/', $relative);
        array_pop($parts);
        foreach ($parts as $part) {
            $current .= '/'.$part;
            if (is_link($current)) {
                return false;
            }
        }

        return ! is_link($root.'/'.$relative);
    }

    private function removeTree(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }
        @rmdir($path);
    }

    private function cleanupSuccessfulUpdate(string $work, ?string $archive, ?string $checksum, ?string $stage): void
    {
        foreach ([$archive, $checksum] as $file) {
            if ($file !== null && is_file($file) && ! @unlink($file)) {
                Log::warning('Docket could not remove a temporary release update file.', ['path' => basename($file)]);
            }
        }

        if ($stage !== null && is_dir($stage)) {
            $this->removeTree($stage);
            if (is_dir($stage)) {
                Log::warning('Docket could not remove the temporary release staging directory.');
            }
        }

        foreach (['code-before-*.zip', 'database-before-*.sqlite'] as $pattern) {
            $backups = glob($work.'/'.$pattern) ?: [];
            usort($backups, static function (string $left, string $right): int {
                $modified = (filemtime($right) ?: 0) <=> (filemtime($left) ?: 0);

                return $modified !== 0 ? $modified : strcmp(basename($right), basename($left));
            });
            foreach (array_slice($backups, 1) as $backup) {
                if (! @unlink($backup)) {
                    Log::warning('Docket could not remove an older update rollback backup.', ['path' => basename($backup)]);
                }
            }
        }
    }

    /**
     * @return array{releases: list<array{version: string, published_at: string, notes: string}>, incomplete: bool}
     */
    private function fetchHistory(string $installed, string $latest): array
    {
        $selected = [];
        $seen = [];
        $incomplete = false;

        for ($page = 1; $page <= self::MAX_HISTORY_PAGES; $page++) {
            $response = Http::acceptJson()
                ->withUserAgent('Docket/'.Docket::VERSION)
                ->timeout(15)
                ->get(self::RELEASES_API, [
                    'per_page' => self::HISTORY_PER_PAGE,
                    'page' => $page,
                ]);

            $failure = $this->historyError($response);
            if ($failure !== null) {
                throw new RuntimeException($failure);
            }

            $payload = $response->json();
            if (! is_array($payload) || ! array_is_list($payload)) {
                throw new RuntimeException('Release history could not be loaded from GitHub. Showing the latest release notes instead.');
            }

            foreach ($payload as $release) {
                if (! is_array($release)) {
                    continue;
                }

                $parsed = $this->stableRelease($release);
                if ($parsed === null || isset($seen[$parsed['version']])) {
                    continue;
                }

                $seen[$parsed['version']] = true;
                if (version_compare($parsed['version'], $installed, '>') && version_compare($parsed['version'], $latest, '<=')) {
                    $selected[] = $parsed;
                }
            }

            if (! $this->hasNextPage((string) $response->header('Link'))) {
                break;
            }

            if ($page === self::MAX_HISTORY_PAGES) {
                $incomplete = true;
            }
        }

        usort($selected, static fn (array $left, array $right): int => version_compare($right['version'], $left['version']));

        if (count($selected) > self::MAX_INCLUDED_RELEASES) {
            $selected = array_slice($selected, 0, self::MAX_INCLUDED_RELEASES);
            $incomplete = true;
        }

        return ['releases' => $selected, 'incomplete' => $incomplete];
    }

    private function historyError(Response $response): ?string
    {
        if ($response->status() === 429 || $this->rateLimited($response)) {
            return 'GitHub is limiting release history requests. Showing the latest release notes instead.';
        }

        if (! $response->successful()) {
            return 'Release history could not be loaded from GitHub. Showing the latest release notes instead.';
        }

        return null;
    }

    private function rateLimited(Response $response): bool
    {
        if ($response->status() !== 403) {
            return false;
        }

        if (trim($response->header('X-RateLimit-Remaining')) === '0') {
            return true;
        }

        return str_contains(strtolower($response->body()), 'rate limit');
    }

    private function hasNextPage(string $link): bool
    {
        return preg_match('/rel="?next"?/', $link) === 1;
    }

    /**
     * @param  array<mixed>  $release
     * @return array{version: string, published_at: string, notes: string}|null
     */
    private function stableRelease(array $release): ?array
    {
        if (($release['draft'] ?? true) !== false || ($release['prerelease'] ?? true) !== false) {
            return null;
        }

        $tag = $release['tag_name'] ?? null;
        if (! is_string($tag) || preg_match('/^v(\d+\.\d+\.\d+)$/', $tag, $matches) !== 1) {
            return null;
        }

        $body = $release['body'] ?? null;

        return [
            'version' => $matches[1],
            'published_at' => is_string($release['published_at'] ?? null) ? $release['published_at'] : '',
            'notes' => is_string($body) ? mb_substr($body, 0, self::MAX_NOTES_CHARS) : '',
        ];
    }
}
