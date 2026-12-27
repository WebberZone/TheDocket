<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Addons\AddonFiles;
use App\Services\Hooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

class AddonManagerTest extends TestCase
{
    use RefreshDatabase;

    private const ID = 'docket-addon-fixture';

    private string $temporary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporary = sys_get_temp_dir().'/docket-addon-test-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->temporary);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temporary);
        File::deleteDirectory(base_path('addons/'.self::ID));
        File::deleteDirectory(app(AddonFiles::class)->previous(self::ID));
        app(AddonFiles::class)->forget(self::ID);

        parent::tearDown();
    }

    public function test_owner_installs_a_zip_then_the_daily_check_applies_a_github_update_and_keeps_the_last_working_version(): void
    {
        $owner = User::factory()->create();
        $archive = $this->archive('1.0.0');
        $this->be($owner);
        $this->from(route('addons.index'))->post(route('addons.install'), $this->upload($archive))
            ->assertRedirect(route('password.confirm'));
        $this->assertDirectoryDoesNotExist(base_path('addons/'.self::ID));

        $this->actingAs($owner)->post(route('addons.install'), $this->upload($archive))
            ->assertRedirect(route('addons.index'))->assertSessionHasNoErrors();
        $this->assertSame('1.0.0', $this->installedVersion());
        $this->assertContains(base_path('addons'), config('backup.backup.source.files.include'));
        $this->assertStringContainsString('addon-fixture.index', $this->artisanOutput('route:list', '--name=addon-fixture'));
        $this->assertStringContainsString('2026_01_01_000000_addon_fixture', $this->artisanOutput('migrate', '--pretend'));

        $this->post(route('addons.automatic', self::ID), ['automatic' => '1'])->assertSessionHasNoErrors();
        $this->fakeGithub('1.1.0', $this->archive('1.1.0'));
        $this->artisan('docket:check-updates')->assertSuccessful();
        $this->assertSame('1.1.0', $this->installedVersion());
        $this->assertDirectoryExists(app(AddonFiles::class)->previous(self::ID));
        $this->webBoot();
        $this->assertDirectoryDoesNotExist(app(AddonFiles::class)->previous(self::ID));

        $this->fakeGithub('1.2.0', $this->archive('1.2.0', broken: true));
        $this->post(route('tools.updates.check'))->assertRedirect('/tools');
        $this->get(route('tools.index'))->assertOk()->assertSee('Fixture changes');
        $this->post(route('addons.update', self::ID), ['version' => '1.2.0'])->assertSessionHasErrors();
        $this->assertSame('1.1.0', $this->installedVersion());
        $this->assertStringContainsString('addon-fixture.index', $this->artisanOutput('route:list', '--name=addon-fixture'));

        $this->post(route('addons.enabled', self::ID), ['enabled' => '0'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('addon-fixture.index', $this->artisanOutput('route:list', '--name=addon-fixture'));
        $this->delete(route('addons.delete', self::ID))->assertSessionHasNoErrors();
        $this->assertDirectoryDoesNotExist(base_path('addons/'.self::ID));
    }

    public function test_a_failed_first_web_boot_restores_the_previous_addon_version(): void
    {
        $this->actingAs(User::factory()->create())->post(route('addons.install'), $this->upload($this->archive('1.0.0')))
            ->assertSessionHasNoErrors();

        $this->fakeGithub('1.1.0', $this->archive('1.1.0', httpFailure: true));
        $this->post(route('tools.updates.check'));
        $this->post(route('addons.update', self::ID), ['version' => '1.1.0'])->assertSessionHasNoErrors();
        $this->assertSame('1.1.0', $this->installedVersion());

        $this->webBoot();

        $this->assertSame('1.0.0', $this->installedVersion());
        $this->assertTrue(app(AddonFiles::class)->state(self::ID)['enabled'] ?? true);
        $this->assertStringContainsString('addon-fixture.index', $this->artisanOutput('route:list', '--name=addon-fixture'));
    }

    public function test_a_pending_update_locks_out_other_boots_until_the_web_boot_finishes(): void
    {
        $this->actingAs(User::factory()->create())->post(route('addons.install'), $this->upload($this->archive('1.0.0')))
            ->assertSessionHasNoErrors();
        $this->fakeGithub('1.1.0', $this->archive('1.1.0'));
        $this->post(route('tools.updates.check'));
        $this->post(route('addons.update', self::ID), ['version' => '1.1.0'])->assertSessionHasNoErrors();

        $input = new InputStream();
        $process = $this->webProcess(['DOCKET_FIXTURE_WAIT_FOR_INPUT' => '1'])->setInput($input);
        $process->start();
        try {
            $process->waitUntil(fn (string $type, string $data): bool => str_contains($data, 'Pending boot fixture'));
            $lock = fopen(app(AddonFiles::class)->statePath().'/.publish.lock', 'r');
            $this->assertIsResource($lock);
            try {
                $this->assertFalse(flock($lock, LOCK_SH | LOCK_NB));
            } finally {
                fclose($lock);
            }

            $input->close();
            $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            $this->assertDirectoryDoesNotExist(app(AddonFiles::class)->previous(self::ID));
        } finally {
            $process->stop(0);
        }
    }

    public function test_a_conflicting_provider_does_not_disable_an_existing_addon_during_the_probe(): void
    {
        $this->actingAs(User::factory()->create())->post(route('addons.install'), $this->upload($this->archive('1.0.0')))
            ->assertSessionHasNoErrors();
        $id = 'zz-docket-addon-fixture';
        $path = base_path('addons/'.$id);
        $fixture = new ZipArchive();
        $fixture->open($this->archive('1.1.0', namespace: 'DocketAddonOther'));
        File::ensureDirectoryExists($path.'/src');
        File::put($path.'/addon.json', str_replace(self::ID, $id, (string) $fixture->getFromName(self::ID.'/addon.json')));
        File::put($path.'/src/FixtureProvider.php', (string) $fixture->getFromName(self::ID.'/src/FixtureProvider.php'));
        $fixture->close();

        try {
            $this->fakeGithub('1.1.0', $this->archive('1.1.0', namespace: 'DocketAddonOther'));
            $this->post(route('tools.updates.check'));
            $this->post(route('addons.update', self::ID), ['version' => '1.1.0']);
            $this->assertTrue(app(AddonFiles::class)->state($id)['enabled'] ?? true);
            $this->assertSame('1.0.0', $this->installedVersion());
        } finally {
            File::deleteDirectory($path);
            app(AddonFiles::class)->forget($id);
        }
    }

    public function test_a_broken_folder_addon_is_turned_off_during_normal_boot(): void
    {
        $this->actingAs(User::factory()->create())->post(route('addons.install'), $this->upload($this->archive('1.0.0')))
            ->assertSessionHasNoErrors();
        file_put_contents(base_path('addons/'.self::ID.'/src/FixtureProvider.php'), $this->provider('1.0.0', broken: true));

        $routes = $this->artisanOutput('route:list', '--json');
        $this->assertStringContainsString('addons.index', $routes);
        $this->assertStringNotContainsString('addon-fixture.index', $routes);
        $this->assertFalse(app(AddonFiles::class)->state(self::ID)['enabled']);
        $this->get(route('addons.index'))->assertOk()->assertSee('The add-on could not load');
    }

    public function test_hosted_accounts_cannot_manage_addons_even_with_update_permission(): void
    {
        config(['docket.hosted' => true]);
        app(Hooks::class)->addFilter('docket.permissions', fn () => ['install-updates']);
        $this->actingAs(User::factory()->create())->get(route('addons.index'))->assertNotFound();
        $this->post(route('addons.install'), $this->upload($this->archive('1.0.0')))->assertNotFound();
        $this->assertDirectoryDoesNotExist(base_path('addons/'.self::ID));
    }

    public function test_incompatible_updates_are_not_downloaded_and_corrupt_checksums_do_not_replace_the_addon(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('addons.install'), $this->upload($this->archive('1.0.0')))
            ->assertSessionHasNoErrors();

        $archive = $this->archive('1.1.0');
        $this->fakeGithub('1.1.0', $archive, '>=99.0.0');
        $this->post(route('tools.updates.check'));
        $this->post(route('addons.update', self::ID), ['version' => '1.1.0'])->assertSessionHasErrors();
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/addon.zip'));

        $this->fakeGithub('1.1.1', $archive, checksum: str_repeat('0', 64));
        $this->post(route('tools.updates.check'));
        $this->post(route('addons.update', self::ID), ['version' => '1.1.1'])->assertSessionHasErrors();
        $this->assertSame('1.0.0', $this->installedVersion());
    }

    private function archive(string $version, bool $broken = false, bool $httpFailure = false, string $namespace = 'DocketAddonFixture'): string
    {
        $path = $this->temporary.'/'.$version.'.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString(self::ID.'/addon.json', json_encode([
            'id' => self::ID,
            'name' => 'Docket fixture',
            'author' => 'Docket',
            'version' => $version,
            'requires' => ['docket' => '>=0.27.0', 'php' => '>=8.3'],
            'provider' => $namespace.'\\FixtureProvider',
            'namespace' => $namespace.'\\',
            'updates' => ['github' => 'DocketTest/addon-fixture'],
        ], JSON_THROW_ON_ERROR));
        $zip->addFromString(self::ID.'/src/FixtureProvider.php', str_replace('DocketAddonFixture', $namespace, $this->provider($version, $broken, $httpFailure)));
        $zip->addFile(base_path('tests/Fixtures/addon/views/index.blade.php'), self::ID.'/views/index.blade.php');
        $zip->addFile(base_path('tests/Fixtures/addon/migrations/2026_01_01_000000_addon_fixture.php'), self::ID.'/migrations/2026_01_01_000000_addon_fixture.php');
        $zip->close();

        return $path;
    }

    private function provider(string $version, bool $broken, bool $httpFailure = false): string
    {
        $code = File::get(base_path('tests/Fixtures/addon/src/FixtureProvider.php.stub'));

        $failure = $broken ? 'throw new \RuntimeException("Broken fixture.");' : '';
        if ($httpFailure) {
            $failure = 'if (! app()->runningInConsole()) { throw new \RuntimeException("Broken HTTP fixture."); }';
        }

        return str_replace(['FIXTURE_VERSION', '// FIXTURE_BOOT'], [$version, $failure], $code);
    }

    private function upload(string $archive): array
    {
        return ['archive' => new UploadedFile($archive, 'addon.zip', 'application/zip', null, true), 'trust' => '1'];
    }

    private function installedVersion(): string
    {
        return json_decode(File::get(base_path('addons/'.self::ID.'/addon.json')), true, flags: JSON_THROW_ON_ERROR)['version'];
    }

    private function webBoot(): void
    {
        $this->webProcess()->mustRun();
    }

    /** @param array<string, string> $env */
    private function webProcess(array $env = []): Process
    {
        return new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $response = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create('/up'));
            exit($response->isSuccessful() ? 0 : 1);
            PHP], base_path(), $env + ['APP_RUNNING_IN_CONSOLE' => 'false', 'APP_ENV' => 'testing'], timeout: 10);
    }

    private function artisanOutput(string ...$arguments): string
    {
        $process = new Process([PHP_BINARY, base_path('artisan'), ...$arguments], base_path(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->temporary.'/addon.sqlite',
            'CACHE_STORE' => 'array',
        ]);
        if (! file_exists($this->temporary.'/addon.sqlite')) {
            touch($this->temporary.'/addon.sqlite');
        }
        $process->mustRun();

        return $process->getOutput();
    }

    private function fakeGithub(string $version, string $archive, string $requires = '>=0.27.0', ?string $checksum = null): void
    {
        $metadata = 'https://github.com/DocketTest/addon-fixture/releases/download/v'.$version.'/update.json';
        $download = 'https://github.com/DocketTest/addon-fixture/releases/download/v'.$version.'/addon.zip';

        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/DocketTest/addon-fixture/releases/latest' => Http::response([
                'assets' => [['name' => 'update.json', 'browser_download_url' => $metadata]],
            ]),
            $metadata => Http::response([
                'version' => $version,
                'download' => $download,
                'sha256' => $checksum ?? hash_file('sha256', $archive),
                'requires' => ['docket' => $requires, 'php' => '>=8.3'],
                'changelog' => 'Fixture changes',
            ]),
            $download => Http::response(File::get($archive)),
            'https://api.github.com/repos/WebberZone/TheDocket/releases/latest' => Http::response([], 503),
        ]);
    }
}
