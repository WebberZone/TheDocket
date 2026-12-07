<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GitHubReleaseUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class GitHubReleaseUpdaterTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private string $temporary;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->temporary = sys_get_temp_dir().'/docket-updater-'.bin2hex(random_bytes(6));
        $this->root = $this->temporary.'/app';
        mkdir($this->root.'/public', 0755, true);
        file_put_contents($this->root.'/public/index.php', '');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->temporary);
        parent::tearDown();
    }

    public function test_only_release_zip_installations_are_supported(): void
    {
        $updater = new GitHubReleaseUpdater($this->root);
        $this->assertTrue($updater->supported());

        file_put_contents($this->root.'/.git', 'gitdir: /tmp/example');
        $this->assertFalse($updater->supported());
    }

    public function test_tools_page_explains_that_git_checkouts_use_the_manual_updater(): void
    {
        $response = $this->withoutVite()->actingAs(User::factory()->create())->get('/tools');

        $response->assertOk()
            ->assertSee('Docket updates')
            ->assertSee('Git checkouts and read-only hosts must use the manual update steps.');
    }

    public function test_available_update_is_a_single_click_without_password_or_confirmation_phrase(): void
    {
        $response = $this->withSession(['release_update' => [
            'available' => true,
            'latest' => '0.12.1',
            'current' => '0.12.0',
            'current_is_newer' => false,
            'name' => 'Docket 0.12.1',
            'notes' => '',
            'published_at' => '2026-12-06T00:00:00Z',
            'download_size' => 1000,
        ]])->withoutVite()->actingAs(User::factory()->create())->get('/tools');

        $response->assertOk()
            ->assertSee('Install update')
            ->assertDontSee('update-password')
            ->assertDontSee('update-confirmation')
            ->assertDontSee('Type UPDATE to confirm');
    }

    public function test_update_installs_without_password_or_confirmation_phrase(): void
    {
        $user = User::factory()->create();
        $updater = \Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldReceive('install')->once()->with('0.12.1');
        $this->app->instance(GitHubReleaseUpdater::class, $updater);

        $this->actingAs($user)
            ->from('/tools')
            ->post('/tools/updates/install', [
                'version' => '0.12.1',
            ])
            ->assertRedirect('/tools')
            ->assertSessionHas('status', 'Docket was updated successfully. Your links, account, settings and stored images were preserved.');
    }

    public function test_update_route_allows_a_few_retries_without_throttling(): void
    {
        $updater = \Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldReceive('install')->times(3)->with('0.12.1');
        $this->app->instance(GitHubReleaseUpdater::class, $updater);
        $this->actingAs(User::factory()->create());

        foreach (range(1, 3) as $_) {
            $this->from('/tools')
                ->post('/tools/updates/install', ['version' => '0.12.1'])
                ->assertRedirect('/tools');
        }
    }

    public function test_checks_latest_stable_release_and_requires_official_archive_and_checksum(): void
    {
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases/latest' => Http::response($this->release(), 200),
        ]);

        $release = (new GitHubReleaseUpdater($this->root))->check();

        $this->assertTrue($release['available']);
        $this->assertSame('99.0.0', $release['latest']);
        $this->assertSame(2048, $release['download_size']);
        Http::assertSentCount(1);
    }

    public function test_an_older_release_needs_no_checksum_and_is_not_reported_as_a_new_update(): void
    {
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases/latest' => Http::response([
                'tag_name' => 'v0.11.0',
                'draft' => false,
                'prerelease' => false,
                'name' => 'Docket 0.11.0',
                'body' => 'Previous release',
                'published_at' => '2026-12-05T00:00:00Z',
                'assets' => [],
            ], 200),
        ]);

        $release = (new GitHubReleaseUpdater($this->root))->check();

        $this->assertFalse($release['available']);
        $this->assertTrue($release['current_is_newer']);
        $this->assertSame('0.11.0', $release['latest']);
        $this->assertSame(0, $release['download_size']);
    }

    public function test_rejects_prereleases_and_releases_without_checksum_assets(): void
    {
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases/latest' => Http::response($this->release(prerelease: true), 200),
        ]);
        try {
            (new GitHubReleaseUpdater($this->root))->check();
            $this->fail('A prerelease should be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('GitHub did not return a stable Docket release.', $exception->getMessage());
        }

        Cache::flush();
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases/latest' => Http::response($this->release(withChecksum: false), 200),
        ]);
        $this->expectException(RuntimeException::class);
        (new GitHubReleaseUpdater($this->root))->check();
    }

    public function test_stages_release_without_overwriting_database_environment_or_private_images(): void
    {
        $archive = $this->makeArchive([
            'docket-0.12.0/' => null,
            'docket-0.12.0/app/Support/Docket.php' => "<?php public const VERSION = '0.12.0';",
            'docket-0.12.0/database/migrations/new_migration.php' => 'migration',
            'docket-0.12.0/database/database.sqlite' => 'database',
            'docket-0.12.0/storage/app/items/image.webp' => 'image',
        ]);
        mkdir($this->root.'/database', 0755, true);
        mkdir($this->root.'/storage/app/items', 0755, true);
        file_put_contents($this->root.'/.env', 'secret');
        file_put_contents($this->root.'/database/database.sqlite', 'database');
        file_put_contents($this->root.'/storage/app/items/image.webp', 'image');
        $stage = $this->temporary.'/stage';
        $method = new \ReflectionMethod(GitHubReleaseUpdater::class, 'extractSafely');
        $method->invoke(new GitHubReleaseUpdater($this->root), $archive, $stage, '0.12.0');
        $apply = new \ReflectionMethod(GitHubReleaseUpdater::class, 'applyFiles');
        $apply->invoke(new GitHubReleaseUpdater($this->root), $stage, $this->root);

        $this->assertFileExists($stage.'/app/Support/Docket.php');
        $this->assertFileExists($stage.'/database/migrations/new_migration.php');
        $this->assertFileDoesNotExist($stage.'/database/database.sqlite');
        $this->assertFileDoesNotExist($stage.'/storage/app/items/image.webp');
        $this->assertSame('secret', file_get_contents($this->root.'/.env'));
        $this->assertSame('database', file_get_contents($this->root.'/database/database.sqlite'));
        $this->assertSame('image', file_get_contents($this->root.'/storage/app/items/image.webp'));
    }

    public function test_allows_the_release_environment_example_but_rejects_environment_secrets(): void
    {
        $method = new \ReflectionMethod(GitHubReleaseUpdater::class, 'extractSafely');
        $archive = $this->makeArchive([
            'docket-0.12.2/' => null,
            'docket-0.12.2/.env.example' => 'APP_ENV=production',
            'docket-0.12.2/app/Support/Docket.php' => "<?php public const VERSION = '0.12.2';",
        ]);
        $stage = $this->temporary.'/environment-example-stage';
        $method->invoke(new GitHubReleaseUpdater($this->root), $archive, $stage, '0.12.2');

        $this->assertFileExists($stage.'/.env.example');

        foreach ([
            'docket-0.12.2/.env' => 'secret',
            'docket-0.12.2/.env.production' => 'secret',
            'docket-0.12.2/config/.env.example' => 'secret',
        ] as $path => $contents) {
            $archive = $this->makeArchive([$path => $contents]);
            $stage = $this->temporary.'/rejected-'.bin2hex(random_bytes(4));

            try {
                $method->invoke(new GitHubReleaseUpdater($this->root), $archive, $stage, '0.12.2');
                $this->fail('Environment secrets and nested environment templates must be rejected.');
            } catch (\ReflectionException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                $this->assertStringContainsString('must not be installed', $exception->getMessage());
            }
        }
    }

    public function test_rejects_archive_path_traversal_before_extracting_files(): void
    {
        $archive = $this->makeArchive([
            'docket-0.12.0/../../outside.txt' => 'unsafe',
        ]);
        $stage = $this->temporary.'/unsafe-stage';
        $method = new \ReflectionMethod(GitHubReleaseUpdater::class, 'extractSafely');

        try {
            $method->invoke(new GitHubReleaseUpdater($this->root), $archive, $stage, '0.12.0');
            $this->fail('A path traversal archive should be rejected.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('unsafe archive path', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->temporary.'/outside.txt');
    }

    public function test_rejects_a_checksum_that_does_not_match_the_zip(): void
    {
        $archive = $this->temporary.'/release.zip';
        file_put_contents($archive, 'zip bytes');
        $checksum = $this->temporary.'/release.zip.sha256';
        file_put_contents($checksum, str_repeat('0', 64).'  docket-0.12.0.zip');
        $method = new \ReflectionMethod(GitHubReleaseUpdater::class, 'verifyChecksum');

        $this->expectException(RuntimeException::class);
        $method->invoke(new GitHubReleaseUpdater($this->root), $archive, $checksum, 'docket-0.12.0.zip');
    }

    public function test_rejects_downloads_that_exceed_the_limit_from_content_length(): void
    {
        Http::fake([
            'https://github.com/*' => Http::response('oversized response', 200, ['Content-Length' => '18']),
        ]);
        $destination = $this->temporary.'/oversized.zip';
        $method = new \ReflectionMethod(GitHubReleaseUpdater::class, 'download');

        try {
            $method->invoke(new GitHubReleaseUpdater($this->root), $this->archiveAsset(), $destination, 10);
            $this->fail('An oversized Content-Length should be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('exceeds the allowed download size', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($destination);
    }

    public function test_stops_and_deletes_a_chunked_download_when_streamed_bytes_exceed_the_limit(): void
    {
        Http::fake([
            'https://github.com/*' => Http::response(str_repeat('x', 20), 200, ['Transfer-Encoding' => 'chunked']),
        ]);
        $destination = $this->temporary.'/chunked.zip';
        $method = new \ReflectionMethod(GitHubReleaseUpdater::class, 'download');

        try {
            $method->invoke(new GitHubReleaseUpdater($this->root), $this->archiveAsset(), $destination, 10);
            $this->fail('A streamed response that exceeds the limit should be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('exceeds the allowed download size', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($destination);
    }

    public function test_code_rollback_restores_replaced_files_and_removes_new_files(): void
    {
        mkdir($this->root.'/app', 0755, true);
        file_put_contents($this->root.'/app/existing.php', 'before');
        $backup = $this->temporary.'/code-before.zip';
        $stage = $this->temporary.'/stage';
        mkdir($stage.'/app', 0755, true);
        file_put_contents($stage.'/app/existing.php', 'after');
        file_put_contents($stage.'/app/new.php', 'new');
        $updater = new GitHubReleaseUpdater($this->root);

        (new \ReflectionMethod(GitHubReleaseUpdater::class, 'backupCode'))->invoke($updater, $this->root, $backup);
        (new \ReflectionMethod(GitHubReleaseUpdater::class, 'applyFiles'))->invoke($updater, $stage, $this->root);
        (new \ReflectionMethod(GitHubReleaseUpdater::class, 'restoreCode'))->invoke($updater, $backup, $stage, $this->root);

        $this->assertSame('before', file_get_contents($this->root.'/app/existing.php'));
        $this->assertFileDoesNotExist($this->root.'/app/new.php');
    }

    public function test_successful_update_cleanup_removes_temporary_files_and_keeps_only_latest_backups(): void
    {
        $work = $this->temporary.'/updates';
        mkdir($work.'/stage-0.14.0/nested', 0755, true);
        $archive = $work.'/docket-0.14.0.zip';
        $checksum = $archive.'.sha256';
        file_put_contents($archive, 'archive');
        file_put_contents($checksum, 'checksum');
        file_put_contents($work.'/stage-0.14.0/nested/file.php', 'staged');
        foreach ([1, 2, 3] as $index) {
            $code = $work.'/code-before-'.$index.'.zip';
            $database = $work.'/database-before-'.$index.'.sqlite';
            file_put_contents($code, 'code backup');
            file_put_contents($database, 'database backup');
            touch($code, 1_700_000_000 + $index);
            touch($database, 1_700_000_000 + $index);
        }

        (new \ReflectionMethod(GitHubReleaseUpdater::class, 'cleanupSuccessfulUpdate'))
            ->invoke(new GitHubReleaseUpdater($this->root), $work, $archive, $checksum, $work.'/stage-0.14.0');

        $this->assertFileDoesNotExist($archive);
        $this->assertFileDoesNotExist($checksum);
        $this->assertDirectoryDoesNotExist($work.'/stage-0.14.0');
        $this->assertFileDoesNotExist($work.'/code-before-1.zip');
        $this->assertFileDoesNotExist($work.'/code-before-2.zip');
        $this->assertFileExists($work.'/code-before-3.zip');
        $this->assertFileDoesNotExist($work.'/database-before-1.sqlite');
        $this->assertFileDoesNotExist($work.'/database-before-2.sqlite');
        $this->assertFileExists($work.'/database-before-3.sqlite');
    }

    public function test_database_backup_reconnects_after_the_update_disconnected_sqlite(): void
    {
        $database = $this->root.'/database/database.sqlite';
        mkdir(dirname($database), 0755, true);
        $pdo = new \PDO('sqlite:'.$database);
        $pdo->exec('CREATE TABLE backup_probe (value TEXT)');
        $pdo->exec("INSERT INTO backup_probe VALUES ('preserved')");
        unset($pdo);

        config([
            'database.connections.sqlite.database' => $database,
            'database.connections.updater_test' => array_merge(config('database.connections.sqlite'), ['database' => $database]),
            'database.default' => 'updater_test',
        ]);
        DB::purge('updater_test');
        DB::connection('updater_test')->getPdo();
        DB::disconnect('updater_test');

        try {
            $work = $this->temporary.'/updates';
            mkdir($work, 0755, true);
            $backup = (new \ReflectionMethod(GitHubReleaseUpdater::class, 'backupDatabase'))
                ->invoke(new GitHubReleaseUpdater($this->root), $work);
            $backupPdo = new \PDO('sqlite:'.$backup);

            $this->assertSame('preserved', $backupPdo->query('SELECT value FROM backup_probe')->fetchColumn());
        } finally {
            DB::purge('updater_test');
            config(['database.default' => 'sqlite']);
        }
    }

    /** @return array<string, string> */
    private function archiveAsset(): array
    {
        return [
            'browser_download_url' => 'https://github.com/WebberZone/TheDocket/releases/download/v0.14.0/docket-0.14.0.zip',
        ];
    }

    /** @return array<string, mixed> */
    private function release(bool $prerelease = false, bool $withChecksum = true): array
    {
        $assets = [[
            'name' => 'docket-99.0.0.zip',
            'state' => 'uploaded',
            'size' => 2048,
            'browser_download_url' => 'https://github.com/WebberZone/TheDocket/releases/download/v99.0.0/docket-99.0.0.zip',
        ]];
        if ($withChecksum) {
            $assets[] = [
                'name' => 'docket-99.0.0.zip.sha256',
                'state' => 'uploaded',
                'size' => 90,
                'browser_download_url' => 'https://github.com/WebberZone/TheDocket/releases/download/v99.0.0/docket-99.0.0.zip.sha256',
            ];
        }

        return [
            'tag_name' => 'v99.0.0',
            'draft' => false,
            'prerelease' => $prerelease,
            'name' => 'Docket 99.0.0',
            'body' => 'Release notes',
            'published_at' => '2026-12-06T00:00:00Z',
            'assets' => $assets,
        ];
    }

    /** @param array<string, string|null> $files */
    private function makeArchive(array $files): string
    {
        $path = $this->temporary.'/'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            if ($content === null) {
                $zip->addEmptyDir(rtrim($name, '/'));
            } else {
                $zip->addFromString($name, $content);
            }
        }
        $zip->close();

        return $path;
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
