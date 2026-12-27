<?php

namespace Tests\Feature;

use App\Services\GitHubReleaseUpdater;
use App\Services\UpdateProgress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase as ApplicationTestCase;
use ZipArchive;

class GitHubReleaseUpdaterTransactionTest extends ApplicationTestCase
{
    private string $temporary;

    private string $root;

    private string $database;

    private string $originalStoragePath;

    private string $originalDatabasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporary = sys_get_temp_dir().'/docket-updater-transaction-'.bin2hex(random_bytes(6));
        $this->root = $this->temporary.'/site';
        $this->database = $this->root.'/database/database.sqlite';
        $this->originalStoragePath = storage_path();
        $this->originalDatabasePath = (string) config('database.connections.sqlite.database');

        foreach (['public', 'app/Support', 'database', 'storage/app', 'storage/framework/cache/data'] as $directory) {
            mkdir($this->root.'/'.$directory, 0755, true);
        }

        file_put_contents($this->root.'/public/index.php', '<?php');
        file_put_contents($this->root.'/artisan', $this->artisanScript());
        file_put_contents($this->root.'/app/Support/Docket.php', "<?php public const VERSION = '0.13.0';");
        file_put_contents($this->root.'/.env', 'preserve environment');
        mkdir($this->root.'/addons/fixture', recursive: true);
        file_put_contents($this->root.'/addons/fixture/addon.json', $this->addonManifest('>=0.27.0'));
        file_put_contents($this->root.'/addons/fixture/keep.txt', 'installed add-on');

        $pdo = new \PDO('sqlite:'.$this->database);
        $pdo->exec('CREATE TABLE preserved (value TEXT NOT NULL)');
        $pdo->exec("INSERT INTO preserved (value) VALUES ('before')");
        unset($pdo);

        app()->useStoragePath($this->root.'/storage');
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'cache.default' => 'array',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->database,
        ]);
        DB::purge('sqlite');
        Cache::flush();
        Artisan::shouldReceive('call')->withAnyArgs()->andReturn(0)->byDefault();
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        $this->removeTree($this->temporary);
        config(['database.connections.sqlite.database' => $this->originalDatabasePath]);
        app()->useStoragePath($this->originalStoragePath);

        parent::tearDown();
    }

    public function test_full_successful_update_preserves_private_state_and_cleans_staging_files(): void
    {
        Artisan::shouldReceive('call')->with('clear-compiled')->once()->andReturn(0);
        $archive = $this->releaseArchive($this->artisanScript());
        $this->fakeRelease($archive);

        $progress = new UpdateProgress();
        $token = $progress->begin('99.0.0');
        $progress->claim($token);

        (new GitHubReleaseUpdater($this->root))->install('99.0.0', $progress);

        $run = $progress->forToken($token);
        $this->assertSame('succeeded', $run['state']);
        $this->assertSame(['done'], collect($run['steps'])->pluck('status')->unique()->all());
        $this->assertStringContainsString("VERSION = '99.0.0'", file_get_contents($this->root.'/app/Support/Docket.php'));
        $this->assertFileExists($this->root.'/app/Support/added-by-update.php');
        $this->assertSame('preserve environment', file_get_contents($this->root.'/.env'));
        $this->assertSame('installed add-on', file_get_contents($this->root.'/addons/fixture/keep.txt'));
        $this->assertFileDoesNotExist($this->root.'/addons/fixture/remove.txt');
        $this->assertSame('before', DB::table('preserved')->value('value'));
        $this->assertSame([], glob($this->root.'/storage/app/updates/docket-*') ?: []);
        $this->assertCount(1, glob($this->root.'/storage/app/updates/code-before-*.zip') ?: []);
        $this->assertCount(1, glob($this->root.'/storage/app/updates/database-before-*.sqlite') ?: []);
    }

    public function test_failed_health_check_restores_code_and_database_and_keeps_rollback_files(): void
    {
        $archive = $this->releaseArchive("<?php if ((\$argv[1] ?? '') === 'route:list') { exit(1); } exit(0);");
        $this->fakeRelease($archive);

        $progress = new UpdateProgress();
        $token = $progress->begin('99.0.0');
        $progress->claim($token);

        try {
            (new GitHubReleaseUpdater($this->root))->install('99.0.0', $progress);
            $this->fail('The failing health check should abort the update.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('health check', $exception->getMessage());
        }

        $run = $progress->forToken($token);
        $this->assertSame('failed', $run['state']);
        $this->assertSame('restored', $run['rollback']);
        $this->assertSame('failed', collect($run['steps'])->firstWhere('key', 'health')['status']);
        $this->assertStringContainsString('health check', (string) $run['error']);
        $this->assertStringContainsString("VERSION = '0.13.0'", file_get_contents($this->root.'/app/Support/Docket.php'));
        $this->assertFileDoesNotExist($this->root.'/app/Support/added-by-update.php');
        $this->assertSame('preserve environment', file_get_contents($this->root.'/.env'));
        $this->assertSame('installed add-on', file_get_contents($this->root.'/addons/fixture/keep.txt'));
        $this->assertFileDoesNotExist($this->root.'/addons/fixture/remove.txt');
        $this->assertSame('before', DB::table('preserved')->value('value'));
        $this->assertCount(1, glob($this->root.'/storage/app/updates/code-before-*.zip') ?: []);
        $this->assertCount(1, glob($this->root.'/storage/app/updates/database-before-*.sqlite') ?: []);
    }

    public function test_rollback_restores_the_database_while_newer_rows_sit_in_the_write_ahead_log(): void
    {
        // Migrations write a row; the open connection below keeps SQLite
        // from checkpointing it on close, so it stays in the -wal file.
        $script = <<<'PHP'
            <?php
            $command = $argv[1] ?? '';
            if ($command === 'migrate') {
                $pdo = new PDO('sqlite:database/database.sqlite');
                $pdo->exec('PRAGMA journal_mode = wal');
                $pdo->exec("UPDATE preserved SET value = 'after'");
                exit(0);
            }
            exit($command === 'route:list' ? 1 : 0);
            PHP;
        $archive = $this->releaseArchive($script);
        $this->fakeRelease($archive);

        $holder = new \PDO('sqlite:'.$this->database);
        $holder->exec('PRAGMA journal_mode = wal');
        $holder->exec('PRAGMA wal_autocheckpoint = 0');
        $holder->query('SELECT count(*) FROM preserved')->fetchAll();

        try {
            (new GitHubReleaseUpdater($this->root))->install('99.0.0');
            $this->fail('The failing health check should abort the update.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('health check', $exception->getMessage());
        } finally {
            unset($holder);
        }

        DB::purge('sqlite');
        $this->assertSame('before', DB::table('preserved')->value('value'));
        $this->assertSame('ok', DB::selectOne('PRAGMA integrity_check')->integrity_check);
    }

    /**
     * The update lock lives in the database being restored: its connection must
     * not carry on writing to the replaced file.
     *
     * @since 0.22.0
     */
    public function test_rollback_leaves_a_sound_database_and_no_update_lock_when_locks_are_stored_in_it(): void
    {
        $pdo = new \PDO('sqlite:'.$this->database);
        $pdo->exec('PRAGMA journal_mode = wal');
        // Free pages, so the compacted backup numbers its pages differently.
        $pdo->exec('CREATE TABLE filler (value TEXT)');
        $pdo->exec('WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 50) INSERT INTO filler SELECT hex(randomblob(2000)) FROM n');
        $pdo->exec('CREATE TABLE cache (key VARCHAR PRIMARY KEY NOT NULL, value TEXT NOT NULL, expiration INTEGER NOT NULL)');
        $pdo->exec('CREATE TABLE cache_locks (key VARCHAR PRIMARY KEY NOT NULL, owner VARCHAR NOT NULL, expiration INTEGER NOT NULL)');
        $pdo->exec('DROP TABLE filler');
        unset($pdo);
        config(['cache.default' => 'database']);

        $script = <<<'PHP'
            <?php
            $command = $argv[1] ?? '';
            if ($command === 'migrate') {
                $pdo = new PDO('sqlite:database/database.sqlite');
                $pdo->exec('CREATE TABLE added (value TEXT)');
                $pdo->exec("UPDATE preserved SET value = 'after'");
                exit(1);
            }
            exit(0);
            PHP;
        $this->fakeRelease($this->releaseArchive($script));

        try {
            (new GitHubReleaseUpdater($this->root))->install('99.0.0');
            $this->fail('The failing migration should abort the update.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('migrations failed', $exception->getMessage());
        }

        DB::purge('sqlite');
        $check = new \PDO('sqlite:'.$this->database);
        $this->assertSame('ok', $check->query('PRAGMA integrity_check')->fetchColumn());
        $this->assertSame('before', $check->query('SELECT value FROM preserved')->fetchColumn());
        $this->assertSame(0, (int) $check->query("SELECT count(*) FROM cache_locks WHERE key LIKE '%docket.release-update'")->fetchColumn());
    }

    /**
     * The web update hands over to a second request through two files: losing
     * either one must undo the update, not leave the site down.
     *
     * @since 0.23.0
     */
    #[DataProvider('handOffFailures')]
    public function test_a_failed_hand_off_to_the_second_request_restores_the_previous_version(string $failing): void
    {
        $this->fakeRelease($this->releaseArchive($this->artisanScript()));
        $folder = $this->temporary.'/progress';
        config(['docket.updates.progress_file' => $folder.'/progress.json']);
        $progress = new UpdateProgress();
        $token = $progress->begin('99.0.0');
        $progress->claim($token);

        // The last command before the hand-off, so everything earlier is recorded.
        Artisan::shouldReceive('call')->with('optimize:clear')->andReturnUsing(function () use ($failing, $folder): int {
            $failing === 'pending' ? @mkdir($this->root.'/storage/app/updates/pending.json') : chmod($folder, 0500);

            return 0;
        });
        Artisan::shouldReceive('call')->with('up')->once()->andReturn(0);

        try {
            (new GitHubReleaseUpdater($this->root))->prepare('99.0.0', $progress);
            $this->fail('The failed hand-off should abort the update.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('could not record', $exception->getMessage());
        } finally {
            chmod($folder, 0700);
        }

        $this->assertStringContainsString("VERSION = '0.13.0'", file_get_contents($this->root.'/app/Support/Docket.php'));
        $this->assertFileDoesNotExist($this->root.'/app/Support/added-by-update.php');
        $this->assertSame('before', DB::table('preserved')->value('value'));
        $this->assertFalse(is_file($this->root.'/storage/app/updates/pending.json'));

        if ($failing === 'pending') {
            $this->assertSame(['failed', 'restored'], [$progress->read()['state'], $progress->read()['rollback']]);
        }
    }

    /**
     * @since 0.23.0
     *
     * @return array<string, array{string}>
     */
    public static function handOffFailures(): array
    {
        return ['the state for the second request' => ['pending'], 'the progress of the run' => ['progress']];
    }

    /**
     * @since 0.23.0
     */
    public function test_a_web_update_hands_over_to_a_second_request_and_finishes(): void
    {
        $this->fakeRelease($this->releaseArchive($this->artisanScript()));
        // The screen sends the second request as soon as the run says prepared.
        $progress = new class() extends UpdateProgress
        {
            public bool $free = false;

            public function prepared(): void
            {
                $lock = Cache::lock('docket.release-update', 5);
                $this->free = $lock->get();
                $lock->release();
                parent::prepared();
            }
        };
        $token = $progress->begin('99.0.0');
        $progress->claim($token);

        (new GitHubReleaseUpdater($this->root))->prepare('99.0.0', $progress);
        $this->assertSame('prepared', $progress->read()['state']);
        $this->assertTrue($progress->free, 'The second request would be refused.');
        $state = json_decode((string) file_get_contents($this->root.'/storage/app/updates/pending.json'), true);
        $this->assertSame([true, true, true], [$state['maintenance'], $state['files_changed'], $state['db_may_change']]);

        $second = new UpdateProgress();
        $this->assertTrue($second->resume($token));
        (new GitHubReleaseUpdater($this->root))->resume($second);
        $this->assertSame('succeeded', $second->read()['state']);
        $this->assertFileDoesNotExist($this->root.'/storage/app/updates/pending.json');
        $this->assertStringContainsString("VERSION = '99.0.0'", file_get_contents($this->root.'/app/Support/Docket.php'));
    }

    /**
     * Laravel's `down` can fail before or after it has taken the site down.
     *
     * @since 0.23.0
     */
    #[DataProvider('maintenanceFailures')]
    public function test_an_update_stops_before_any_backup_when_maintenance_mode_fails(bool $down): void
    {
        $this->fakeRelease($this->releaseArchive($this->artisanScript()));
        $progress = new UpdateProgress();
        $token = $progress->begin('99.0.0');
        $progress->claim($token);

        Artisan::shouldReceive('call')->with('down', ['--retry' => 60, '--render' => 'maintenance'])->once()->andReturnUsing(function () use ($down): int {
            if ($down) {
                file_put_contents(storage_path('framework/down'), '{}');
            }

            return 1;
        });
        Artisan::shouldReceive('call')->with('up')->times($down ? 1 : 0)->andReturn(0);

        try {
            (new GitHubReleaseUpdater($this->root))->prepare('99.0.0', $progress);
            $this->fail('The update should not go on with the site up.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('maintenance mode', $exception->getMessage());
        }

        $this->assertSame('failed', $progress->read()['state']);
        $this->assertStringContainsString("VERSION = '0.13.0'", file_get_contents($this->root.'/app/Support/Docket.php'));
        $this->assertFileDoesNotExist($this->root.'/app/Support/added-by-update.php');
        $this->assertSame([], [...glob($this->root.'/storage/app/updates/code-before-*') ?: [], ...glob($this->root.'/storage/app/updates/database-before-*') ?: []]);
    }

    /**
     * @since 0.23.0
     *
     * @return array<string, array{bool}>
     */
    public static function maintenanceFailures(): array
    {
        return ['before the site is down' => [false], 'after the site is down' => [true]];
    }

    public function test_incompatible_addons_block_a_core_update_before_the_release_download(): void
    {
        file_put_contents($this->root.'/addons/fixture/addon.json', $this->addonManifest('>=0.27.0 <99.0.0'));
        $this->fakeRelease($this->releaseArchive($this->artisanScript()));

        try {
            (new GitHubReleaseUpdater($this->root))->install('99.0.0');
            $this->fail('The incompatible add-on should block the update.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Turn off the fixture add-on', $exception->getMessage());
        }

        Http::assertNotSent(fn (Request $request) => str_starts_with($request->url(), 'https://github.com/'));
    }

    private function addonManifest(string $requirement): string
    {
        return json_encode([
            'id' => 'fixture',
            'name' => 'Fixture',
            'version' => '1.0.0',
            'author' => 'Docket',
            'requires' => ['docket' => $requirement, 'php' => '>=8.3'],
            'provider' => 'Demo\\Provider',
            'namespace' => 'Demo\\',
            'updates' => ['url' => 'https://example.com/update.json'],
        ], JSON_THROW_ON_ERROR);
    }

    private function fakeRelease(string $archive): void
    {
        $archiveName = 'docket-99.0.0.zip';
        $checksumName = $archiveName.'.sha256';
        $tag = 'v99.0.0';
        $release = [
            'tag_name' => $tag,
            'draft' => false,
            'prerelease' => false,
            'name' => 'Docket 99.0.0',
            'body' => 'Integration fixture',
            'published_at' => '2026-12-06T00:00:00Z',
            'assets' => [
                [
                    'name' => $archiveName,
                    'state' => 'uploaded',
                    'size' => strlen($archive),
                    'browser_download_url' => 'https://github.com/WebberZone/TheDocket/releases/download/'.$tag.'/'.$archiveName,
                ],
                [
                    'name' => $checksumName,
                    'state' => 'uploaded',
                    'size' => 90,
                    'browser_download_url' => 'https://github.com/WebberZone/TheDocket/releases/download/'.$tag.'/'.$checksumName,
                ],
            ],
        ];

        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases/latest' => Http::response($release, 200),
            'https://github.com/*' => function (Request $request) use ($archive, $archiveName) {
                if (str_ends_with($request->url(), '.sha256')) {
                    return Http::response(hash('sha256', $archive).'  '.$archiveName, 200);
                }

                return Http::response($archive, 200);
            },
        ]);
    }

    private function releaseArchive(string $artisan): string
    {
        $path = $this->temporary.'/release.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('docket-99.0.0/app/Support/Docket.php', "<?php public const VERSION = '99.0.0';");
        $zip->addFromString('docket-99.0.0/app/Support/added-by-update.php', '<?php');
        $zip->addFromString('docket-99.0.0/artisan', $artisan);
        $zip->addFromString('docket-99.0.0/public/index.php', '<?php');
        $zip->addFromString('docket-99.0.0/addons/fixture/keep.txt', 'release file');
        $zip->addFromString('docket-99.0.0/addons/fixture/remove.txt', 'release file');
        $zip->close();

        return (string) file_get_contents($path);
    }

    private function artisanScript(): string
    {
        return '<?php exit(0);';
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
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($path);
    }
}
