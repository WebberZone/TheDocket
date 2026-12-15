<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GitHubReleaseUpdater;
use App\Services\UpdateProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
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

    public function test_update_installs_without_password_or_confirmation_phrase(): void
    {
        $user = User::factory()->create();
        $updater = \Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldReceive('install')->times(3)->with('0.12.1', \Mockery::type(UpdateProgress::class));
        $this->app->instance(GitHubReleaseUpdater::class, $updater);

        $this->actingAs($user)->from('/tools')
            ->post('/tools/updates/install', ['version' => '0.12.1'])
            ->assertRedirect('/tools')
            ->assertSessionHas('status', 'Docket was updated successfully. Your links, account, settings and stored images were preserved.');

        foreach (range(1, 2) as $_) {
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
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/releases?'));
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

    public function test_release_history_includes_every_newer_stable_release_up_to_the_selected_latest(): void
    {
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases*' => Http::response([
                $this->historyRelease('v0.21.0', 'Too new'),
                $this->historyRelease('v0.20.1', "### Added\n\n- Current"),
                $this->historyRelease('v0.20.0', 'Previous minor'),
                $this->historyRelease('v0.19.0', 'Skipped'),
                $this->historyRelease('v0.18.0', 'Installed'),
                $this->historyRelease('v0.17.2', 'Older'),
                $this->historyRelease('v0.20.1', 'Duplicate'),
                $this->historyRelease('v0.20.2', 'Draft', draft: true),
                $this->historyRelease('v0.20.3-beta', 'Pre-release tag'),
                $this->historyRelease('v0.20.3', 'Pre-release flag', prerelease: true),
                $this->historyRelease('not-a-version', 'Malformed'),
                ['tag_name' => 'v0.19.1', 'body' => 'Missing stability flags'],
                $this->historyRelease('v0.19.2', null),
            ], 200),
        ]);

        $history = (new GitHubReleaseUpdater($this->root))->history('0.20.1', '0.18.0');

        $this->assertFalse($history['incomplete']);
        $this->assertSame(['0.20.1', '0.20.0', '0.19.2', '0.19.0'], array_column($history['releases'], 'version'));
        $this->assertSame("### Added\n\n- Current", $history['releases'][0]['notes']);
        $this->assertSame('', $history['releases'][2]['notes']);
        Http::assertSentCount(1);
    }

    public function test_release_history_for_a_single_update_excludes_the_installed_version(): void
    {
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases*' => Http::response([
                $this->historyRelease('v0.20.1', 'Only this one'),
                $this->historyRelease('v0.20.0', 'Installed'),
                $this->historyRelease('v0.19.0', 'Older'),
            ], 200),
        ]);

        $history = (new GitHubReleaseUpdater($this->root))->history('0.20.1', '0.20.0');

        $this->assertSame(['0.20.1'], array_column($history['releases'], 'version'));
        $this->assertFalse($history['incomplete']);
    }

    public function test_release_history_is_empty_when_nothing_newer_is_available(): void
    {
        $updater = new GitHubReleaseUpdater($this->root);

        $this->assertSame(['releases' => [], 'incomplete' => false], $updater->history('0.20.0', '0.20.0'));
        $this->assertSame(['releases' => [], 'incomplete' => false], $updater->history('0.19.0', '0.20.0'));
        Http::assertNothingSent();
    }

    public function test_release_history_orders_versions_numerically(): void
    {
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases*' => Http::response([
                $this->historyRelease('v0.9.0', 'Nine', published: '2026-12-01T00:00:00Z'),
                $this->historyRelease('v0.20.0', 'Twenty', published: '2026-01-01T00:00:00Z'),
                $this->historyRelease('v0.10.0', 'Ten', published: '2026-06-01T00:00:00Z'),
            ], 200),
        ]);

        $history = (new GitHubReleaseUpdater($this->root))->history('0.20.0', '0.8.0');

        $this->assertSame(['0.20.0', '0.10.0', '0.9.0'], array_column($history['releases'], 'version'));
    }

    public function test_release_history_paginates_and_drops_duplicate_versions(): void
    {
        Http::fake(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $page = (int) ($query['page'] ?? 0);

            if ($page === 1) {
                return Http::response([
                    $this->historyRelease('v0.20.2', 'Newest'),
                    $this->historyRelease('v0.20.2', 'Duplicate on the first page'),
                ], 200, ['Link' => '<https://api.github.com/repos/WebberZone/TheDocket/releases?per_page=100&page=2>; rel="next"']);
            }

            return Http::response([
                $this->historyRelease('v0.20.2', 'Duplicate from the next page'),
                $this->historyRelease('v0.20.1', 'Previous'),
                $this->historyRelease('v0.18.0', 'Installed'),
            ], 200);
        });

        $history = (new GitHubReleaseUpdater($this->root))->history('0.20.2', '0.18.0');

        $this->assertFalse($history['incomplete']);
        $this->assertSame(['0.20.2', '0.20.1'], array_column($history['releases'], 'version'));
        $this->assertSame('Newest', $history['releases'][0]['notes']);
        Http::assertSentCount(2);
    }

    public function test_release_history_is_incomplete_when_pagination_reaches_its_page_limit(): void
    {
        Http::fake(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $page = (int) ($query['page'] ?? 0);
            $version = '0.20.'.$page;

            return Http::response([
                $this->historyRelease('v'.$version, 'Page '.$page),
            ], 200, ['Link' => '<https://api.github.com/repos/WebberZone/TheDocket/releases?per_page=100&page='.($page + 1).'>; rel="next"']);
        });

        $history = (new GitHubReleaseUpdater($this->root))->history('0.20.9', '0.20.0');

        $this->assertTrue($history['incomplete']);
        $this->assertSame(['0.20.3', '0.20.2', '0.20.1'], array_column($history['releases'], 'version'));
        Http::assertSentCount(3);
    }

    public function test_release_history_is_cached_for_ten_minutes_and_keyed_by_both_versions(): void
    {
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases*' => Http::response([
                $this->historyRelease('v0.21.0', 'Cached'),
                $this->historyRelease('v0.22.0', 'Other latest'),
            ], 200),
        ]);
        $updater = new GitHubReleaseUpdater($this->root);

        $first = $updater->history('0.21.0', '0.20.0');
        $this->travel(9)->minutes();
        $second = $updater->history('0.21.0', '0.20.0');
        Http::assertSentCount(1);
        $this->assertSame($first, $second);

        $this->travel(2)->minutes();
        $updater->history('0.21.0', '0.20.0');
        Http::assertSentCount(2);

        $otherPair = $updater->history('0.22.0', '0.20.0');
        $this->assertSame(['0.22.0', '0.21.0'], array_column($otherPair['releases'], 'version'));
        Http::assertSentCount(3);
    }

    public function test_release_history_failures_are_not_cached_and_do_not_start_an_install(): void
    {
        $attempt = 0;
        Http::fake(function () use (&$attempt) {
            $attempt++;

            if ($attempt === 1) {
                return Http::response(['message' => 'API rate limit exceeded'], 403, [
                    'X-RateLimit-Remaining' => '0',
                ]);
            }

            if ($attempt === 2) {
                return Http::response('', 429);
            }

            return Http::response('unavailable', 503);
        });
        $updater = new GitHubReleaseUpdater($this->root);

        try {
            $updater->history('0.21.0', '0.20.0');
            $this->fail('A rate limit should fail the history request.');
        } catch (RuntimeException $exception) {
            $this->assertSame('GitHub is limiting release history requests. Showing the latest release notes instead.', $exception->getMessage());
        }

        try {
            $updater->history('0.21.0', '0.20.0');
            $this->fail('A retried rate limit should reach GitHub again.');
        } catch (RuntimeException $exception) {
            $this->assertSame('GitHub is limiting release history requests. Showing the latest release notes instead.', $exception->getMessage());
        }

        try {
            $updater->history('0.21.0', '0.20.0');
            $this->fail('A GitHub error should fail the history request.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Release history could not be loaded from GitHub. Showing the latest release notes instead.', $exception->getMessage());
        }

        $this->assertSame(3, $attempt);
    }

    public function test_release_history_truncates_very_long_notes(): void
    {
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases*' => Http::response([
                $this->historyRelease('v0.20.1', str_repeat('n', 20_001)),
            ], 200),
        ]);

        $history = (new GitHubReleaseUpdater($this->root))->history('0.20.1', '0.20.0');

        $this->assertSame(20_000, strlen($history['releases'][0]['notes']));
    }

    /**
     * @return array<string, mixed>
     */
    private function historyRelease(string $tag, ?string $body, bool $draft = false, bool $prerelease = false, string $published = '2026-12-15T00:00:00Z'): array
    {
        return [
            'tag_name' => $tag,
            'draft' => $draft,
            'prerelease' => $prerelease,
            'body' => $body,
            'published_at' => $published,
        ];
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
