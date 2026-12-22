<?php

namespace App\Services;

use App\Exceptions\InstallStateUnknownException;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\PhpExecutableFinder;
use Throwable;

/**
 * The installation engine shared by the console installer
 * (php artisan docket:install) and the web installer (/install).
 * Each step is a small idempotent method so either front-end can run
 * them one at a time and narrate progress in its own way.
 *
 * Docket has exactly one account, and the web installer is reachable by
 * anyone who finds a fresh deployment, so installation is guarded three
 * ways: installations are serialised by a lock and re-check ownership
 * inside it, createOwner() refuses outright once any account exists, and
 * a marker file keeps the installer closed even when the database can't be
 * read. The first visitor to a fresh public install can claim its account.
 */
class Installer
{
    public function __construct(protected Application $app) {}

    /**
     * Docket counts as installed once the installed marker exists or an
     * account does. A missing SQLite file is a fresh install; any other
     * database error is not proof of anything, so it fails closed rather
     * than reopening the installer on a live site.
     *
     * @throws InstallStateUnknownException
     */
    public function isInstalled(): bool
    {
        if (is_file($this->statePath('installed'))) {
            return true;
        }

        try {
            return Schema::hasTable('users') && User::query()->exists();
        } catch (Throwable $e) {
            if ($this->databaseIsMissing()) {
                return false;
            }

            throw new InstallStateUnknownException(
                'Docket could not read its database to check whether it is installed, so the installer stays closed. Check storage/logs/laravel.log.',
                previous: $e,
            );
        }
    }

    /**
     * Record a finished installation so the browser installer stays closed.
     */
    public function markInstalled(): void
    {
        $this->ensureStateDirectory();
        @file_put_contents($this->statePath('installed'), now()->toIso8601String()."\n");
        @unlink($this->statePath('reset-access'));
    }

    public function prepareResetInstallAccess(): string
    {
        $token = Str::random(64);
        $this->ensureStateDirectory();
        $written = file_put_contents($this->statePath('reset-access'), hash('sha256', $token)."\n");

        if ($written === false) {
            throw new RuntimeException('Could not prepare secure access to the installer. The reset was cancelled.');
        }

        @chmod($this->statePath('reset-access'), 0600);

        return $token;
    }

    public function finishResetInstall(): void
    {
        @unlink($this->statePath('installed'));
        @unlink($this->statePath('cron-token'));
    }

    public function cancelResetInstall(): void
    {
        @unlink($this->statePath('reset-access'));
    }

    public function resetInstallIsPending(): bool
    {
        return is_file($this->statePath('reset-access'));
    }

    public function canAccessResetInstall(?string $token): bool
    {
        if (! $token || ! is_file($this->statePath('reset-access'))) {
            return false;
        }

        $stored = trim((string) file_get_contents($this->statePath('reset-access')));

        return $stored !== '' && hash_equals($stored, hash('sha256', $token));
    }

    /**
     * The token that authorises the web cron URL (GET /api/cron/{token})
     * for hosts that cannot run cron at all. Created lazily; markInstalled()
     * leaves this file alone — the
     * URL keeps working after installation.
     */
    public function cronToken(): string
    {
        $path = $this->statePath('cron-token');

        if (! is_file($path)) {
            $this->ensureStateDirectory();
            file_put_contents($path, Str::random(40)."\n");
            @chmod($path, 0600);
        }

        return trim((string) file_get_contents($path));
    }

    public function regenerateCronToken(): string
    {
        @unlink($this->statePath('cron-token'));

        return $this->cronToken();
    }

    /**
     * The single cron line a deployment needs: it runs the scheduler every
     * minute, and the scheduler in turn drains the queue, beats the
     * heartbeat and runs the backups.
     */
    public function cronLine(): string
    {
        return '* * * * * cd '.$this->app->basePath().' && '.$this->cliPhp().' artisan schedule:run >> /dev/null 2>&1';
    }

    /**
     * The PHP binary to run artisan with, and to put in the cron line. Under
     * php-fpm PHP_BINARY is the FPM binary, and on some hosts it is empty
     * even under the CLI, so the versioned and generic CLI names in
     * PHP_BINDIR and Symfony's finder are tried before plain `php`. Never empty.
     */
    public function cliPhp(): string
    {
        $configured = config('docket.php_binary');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        if (PHP_SAPI === 'cli' && trim(PHP_BINARY) !== '' && ! str_contains(basename(PHP_BINARY), 'fpm')) {
            return PHP_BINARY;
        }

        $versioned = PHP_BINDIR.DIRECTORY_SEPARATOR.'php'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $generic = PHP_BINDIR.DIRECTORY_SEPARATOR.'php';

        foreach ([$versioned, $generic] as $candidate) {
            // is_executable() can warn under open_basedir; silence it.
            if (@is_executable($candidate)) {
                return $candidate;
            }
        }

        $found = (new PhpExecutableFinder())->find(false);

        return is_string($found) && $found !== '' ? $found : 'php';
    }

    /**
     * Take the installation lock without waiting: a second installation
     * running at the same moment is told to try again rather than queued
     * behind the first.
     *
     * @return resource|null the lock handle, or null when it is held
     */
    public function acquireLock()
    {
        $this->ensureStateDirectory();
        $handle = fopen($this->statePath('install.lock'), 'c');

        if ($handle === false) {
            throw new RuntimeException('Could not open the installation lock file.');
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }

    /**
     * @param  resource  $handle
     */
    public function releaseLock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /**
     * Environment checks for the requirements screen. Blocking entries
     * must pass before installation can proceed; the rest are advisory.
     *
     * @return list<array{label: string, ok: bool, blocking: bool, hint: string}>
     */
    public function requirements(): array
    {
        $envPath = $this->app->environmentFilePath();
        $envWritable = file_exists($envPath)
            ? is_writable($envPath)
            : is_writable($this->app->environmentPath());

        $checks = [
            [
                'label' => 'PHP 8.3 or newer (running '.PHP_VERSION.')',
                'ok' => version_compare(PHP_VERSION, '8.3.0', '>='),
                'blocking' => true,
                'hint' => 'Upgrade PHP to 8.3+.',
            ],
        ];

        foreach (['pdo_sqlite', 'mbstring', 'fileinfo', 'dom', 'xml', 'curl'] as $extension) {
            $checks[] = [
                'label' => "PHP extension: {$extension}",
                'ok' => extension_loaded($extension),
                'blocking' => true,
                'hint' => "Install/enable the {$extension} PHP extension.",
            ];
        }

        $checks[] = [
            'label' => 'SQLite with full-text search (FTS5)',
            'ok' => $this->hasFts5(),
            'blocking' => true,
            'hint' => 'Search needs an SQLite build with FTS5 (standard on current Debian, Ubuntu and Homebrew PHP).',
        ];

        $writable = [
            '.env file location' => $envWritable,
            'storage/ directory' => is_writable($this->app->storagePath()),
            'bootstrap/cache/ directory' => is_writable($this->app->bootstrapPath('cache')),
            'database/ directory' => is_writable(dirname($this->sqlitePath() ?? database_path('database.sqlite'))),
        ];

        foreach ($writable as $label => $ok) {
            $checks[] = [
                'label' => "Writable: {$label}",
                'ok' => $ok,
                'blocking' => true,
                'hint' => 'Fix ownership/permissions for the web server user (e.g. chown -R www-data).',
            ];
        }

        $checks[] = [
            'label' => 'Frontend assets built (public/build)',
            'ok' => file_exists(public_path('build/manifest.json')),
            'blocking' => false,
            'hint' => 'Run: pnpm install && pnpm run build',
        ];

        $checks[] = [
            'label' => 'PHP extension: intl (used to normalise international domain names)',
            'ok' => extension_loaded('intl'),
            'blocking' => false,
            'hint' => 'Install the intl PHP extension; without it, non-ASCII domains are compared as typed.',
        ];

        $checks[] = [
            'label' => 'PHP extension: zip',
            'ok' => extension_loaded('zip'),
            'blocking' => true,
            'hint' => 'Install the zip PHP extension; it is required by the runtime dependencies.',
        ];

        if ($this->offsiteBackupsConfigured()) {
            $checks[] = [
                'label' => 'SQLite backup tool (sqlite3)',
                'ok' => (new ExecutableFinder())->find('sqlite3') !== null,
                'blocking' => true,
                'hint' => 'Install the sqlite3 command-line tool to enable SQLite backups.',
            ];
        }

        return $checks;
    }

    /**
     * Human-readable descriptions of every failing blocking requirement.
     *
     * @return list<string>
     */
    public function blockingProblems(): array
    {
        $problems = [];

        foreach ($this->requirements() as $check) {
            if ($check['blocking'] && ! $check['ok']) {
                $problems[] = $check['label'].' — '.$check['hint'];
            }
        }

        return $problems;
    }

    /**
     * @return bool whether a new .env was created (false = already existed)
     */
    public function ensureEnvFile(): bool
    {
        $envPath = $this->app->environmentFilePath();

        if (file_exists($envPath)) {
            return false;
        }

        $example = $this->app->environmentPath().DIRECTORY_SEPARATOR.'.env.example';

        if (! copy($example, $envPath)) {
            throw new RuntimeException("Could not create {$envPath} from .env.example.");
        }

        return true;
    }

    /**
     * Writes a fresh APP_KEY directly rather than calling key:generate,
     * whose replacement regex anchors on the key the app booted with —
     * which is empty/stale when .env was only just created above.
     *
     * @return bool whether a key was generated (false = already present)
     */
    public function ensureAppKey(): bool
    {
        $contents = (string) file_get_contents($this->app->environmentFilePath());

        if (preg_match('/^APP_KEY=\S+/m', $contents)) {
            return false;
        }

        $key = 'base64:'.base64_encode(random_bytes(32));

        $this->writeEnvValues(['APP_KEY' => $key]);

        if (! config('app.key')) {
            config(['app.key' => $key]);
        }

        return true;
    }

    /**
     * Set keys in the .env file, replacing existing (or commented-out)
     * lines and appending anything not present.
     *
     * @param  array<string, string>  $values
     */
    public function writeEnvValues(array $values): void
    {
        $path = $this->app->environmentFilePath();
        $contents = (string) file_get_contents($path);

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->formatEnvValue($value);
            $pattern = '/^#?\h*'.preg_quote($key, '/').'=.*$/m';

            if (preg_match($pattern, $contents)) {
                $contents = (string) preg_replace($pattern, $line, $contents, 1);
            } else {
                $contents = rtrim($contents, "\n")."\n".$line."\n";
            }
        }

        file_put_contents($path, $contents);
    }

    /**
     * Values that harden a finished install for the public internet: no
     * debug pages, no debug logging, and a Secure session cookie when the
     * site is served over HTTPS. Local installs skip these and keep the
     * developer-friendly .env.example defaults.
     *
     * @return array<string, string>
     */
    public function productionEnvValues(string $appUrl): array
    {
        $values = [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'LOG_LEVEL' => 'warning',
        ];

        if (str_starts_with($appUrl, 'https://')) {
            $values['SESSION_SECURE_COOKIE'] = 'true';
        }

        return $values;
    }

    /**
     * Whether the URL points at the machine the installer is running on.
     * Covers loopback addresses and the local-development TLDs that
     * Laravel Herd/Valet and mDNS use, which never resolve publicly.
     */
    public function isLocalUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
            return true;
        }

        return str_ends_with($host, '.test') || str_ends_with($host, '.local');
    }

    /**
     * The default SQLite database lives at database/database.sqlite; create
     * it (and its directory) so the first migrate has somewhere to run.
     */
    public function ensureSqliteDatabase(): void
    {
        $path = $this->sqlitePath();

        if ($path === null || file_exists($path)) {
            return;
        }

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        touch($path);
    }

    public function migrate(): bool
    {
        return Artisan::call('migrate', ['--force' => true]) === 0;
    }

    public function ownerExists(string $email): bool
    {
        return User::query()->where('email', $email)->exists();
    }

    /**
     * Whether any account exists. Docket has one, whatever its email.
     */
    public function hasOwner(): bool
    {
        return User::query()->exists();
    }

    /**
     * @throws RuntimeException when an account already exists
     */
    public function createOwner(string $name, string $email, string $plainPassword): User
    {
        if ($this->hasOwner()) {
            throw new RuntimeException('Docket already has its owner account; it does not create a second one.');
        }

        // The User model's 'hashed' cast hashes the plain password.
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $plainPassword,
        ]);
    }

    protected function statePath(string $file): string
    {
        return rtrim((string) config('docket.install.state_path'), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$file;
    }

    protected function ensureStateDirectory(): void
    {
        $directory = dirname($this->statePath('x'));

        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
    }

    /**
     * True only for a fresh install: SQLite whose database file doesn't
     * exist yet (or is still empty).
     */
    protected function databaseIsMissing(): bool
    {
        $path = $this->sqlitePath();

        return $path !== null && (! is_file($path) || filesize($path) === 0);
    }

    /**
     * Whether this PHP's SQLite library was compiled with FTS5, which the
     * items_fts search index needs.
     */
    protected function hasFts5(): bool
    {
        if (! extension_loaded('pdo_sqlite')) {
            return false;
        }

        try {
            $pdo = new PDO('sqlite::memory:');
            $pdo->exec('CREATE VIRTUAL TABLE fts5_probe USING fts5(body)');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Path of the SQLite database file, or null when the default
     * connection is not file-backed SQLite (e.g. :memory: in tests).
     */
    protected function sqlitePath(): ?string
    {
        $connection = 'database.connections.'.config('database.default');

        if (config($connection.'.driver') !== 'sqlite') {
            return null;
        }

        $path = config($connection.'.database');

        return is_string($path) && $path !== ':memory:' ? $path : null;
    }

    protected function offsiteBackupsConfigured(): bool
    {
        $disk = config('filesystems.disks.offsite', []);

        return filled($disk['bucket'] ?? null)
            && filled($disk['key'] ?? null)
            && filled($disk['secret'] ?? null);
    }

    protected function formatEnvValue(string $value): string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_.\-\/:@]+$/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"'], ['\\\\', '\"'], $value).'"';
    }
}
