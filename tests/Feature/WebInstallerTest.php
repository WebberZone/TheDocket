<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Models\User;
use App\Services\Features;
use App\Services\Installer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class WebInstallerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Scratch directory the installer's .env work is redirected to, so the
     * project's real .env is never touched by these tests.
     */
    private string $envDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->envDir = sys_get_temp_dir().'/docket-web-install-test-'.Str::random(8);
        mkdir($this->envDir);
        copy(base_path('.env.example'), $this->envDir.'/.env.example');

        $this->app->useEnvironmentPath($this->envDir);
    }

    protected function tearDown(): void
    {
        @unlink($this->envDir.'/.env');
        @unlink($this->envDir.'/.env.example');
        @rmdir($this->envDir);

        parent::tearDown();
    }

    /** @return array<string, string> */
    private function validPayload(): array
    {
        return [
            'url' => 'https://docket.example.com',
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'super-secret-99',
            'password_confirmation' => 'super-secret-99',
            'timezone' => 'Europe/London',
        ];
    }

    public function test_installs_and_creates_the_owner(): void
    {
        $response = $this->post('/install/setup', $this->validPayload() + ['features_submitted' => '1', 'features' => ['feeds' => '1', 'link-checks' => '1']]);

        $response->assertOk()
            ->assertSee('Docket is installed')
            ->assertSee(app(Installer::class)->cronLine());

        $user = User::query()->where('email', 'jane@example.com')->firstOrFail();
        $this->assertSame('Jane Doe', $user->name);
        $this->assertTrue(Hash::check('super-secret-99', $user->password));

        $this->assertSame(1, User::query()->count());
        $this->assertFileExists($this->installState.'/installed');
        $this->assertFalse((bool) settings('network.behind_cloudflare'));
        $this->assertTrue((bool) settings('link_check.enabled'));
        $this->assertFalse(app(Features::class)->enabled(Feature::Rules));

        $env = (string) file_get_contents($this->envDir.'/.env');
        $this->assertStringContainsString('APP_URL=https://docket.example.com', $env);
        // The owner's identity lives only in the database — no active
        // DOCKET_USER_* key is written (commented .env.example lines are
        // fine to carry through).
        $this->assertDoesNotMatchRegularExpression('/^DOCKET_USER_/m', $env);
        $this->assertMatchesRegularExpression('/^APP_KEY="?base64:/m', $env);
        $this->assertStringContainsString('APP_TIMEZONE=Europe/London', $env);
        $this->assertStringNotContainsString('super-secret-99', $env);
    }

    public function test_installer_disabled_once_installed(): void
    {
        User::factory()->create();

        $this->get('/install')->assertRedirect(route('login'));
        $this->get('/install/setup')->assertRedirect(route('login'));
        $this->post('/install/setup', $this->validPayload())->assertRedirect(route('login'));

        $this->assertSame(0, User::query()->where('email', 'jane@example.com')->count());
    }

    public function test_the_marker_keeps_the_installer_closed_even_with_no_accounts(): void
    {
        app(Installer::class)->markInstalled();

        $this->get('/install')->assertRedirect(route('login'));
        $this->post('/install/setup', $this->validPayload())->assertRedirect(route('login'));
        $this->assertSame(0, User::query()->count());
    }

    public function test_concurrent_installs_cannot_create_two_owners(): void
    {
        // Pause the first installation just before it creates its account
        // and run a complete second one in that window, as two overlapping
        // requests would. The second is refused by the lock.
        $real = new Installer($this->app);
        $installer = Mockery::mock(Installer::class, [$this->app])->makePartial();
        $second = null;

        $installer->shouldReceive('createOwner')->andReturnUsing(function (string $name, string $email, string $password) use (&$second, $real) {
            $second ??= $this->post('/install/setup', array_replace($this->validPayload(), ['email' => 'intruder@example.com']));

            return $real->createOwner($name, $email, $password);
        });
        $this->app->instance(Installer::class, $installer);

        $this->post('/install/setup', $this->validPayload())->assertOk()->assertSee('Docket is installed');

        $this->assertNotNull($second);
        $second->assertStatus(409)->assertSee('Another installation is running');
        $this->assertSame(['jane@example.com'], User::query()->pluck('email')->all());
    }

    public function test_a_failed_public_install_does_not_leave_debug_mode_on(): void
    {
        $installer = Mockery::mock(Installer::class, [$this->app])->makePartial();
        $installer->shouldReceive('migrate')->andReturn(false);
        $this->app->instance(Installer::class, $installer);

        $this->post('/install/setup', $this->validPayload())
            ->assertStatus(500)
            ->assertSee('Database migrations failed');

        $env = (string) file_get_contents($this->envDir.'/.env');
        $this->assertMatchesRegularExpression('/^APP_ENV=production$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=false$/m', $env);
        $this->assertDoesNotMatchRegularExpression('/^APP_URL=https:\/\/docket\.example\.com$/m', $env);
        $this->assertSame(0, User::query()->count());
    }

    public function test_an_unexpected_install_error_is_logged_not_shown(): void
    {
        $installer = Mockery::mock(Installer::class, [$this->app])->makePartial();
        $installer->shouldReceive('migrate')
            ->andThrow(new \PDOException('SQLSTATE[HY000]: unable to open database file /srv/secret/path/database.sqlite'));
        $this->app->instance(Installer::class, $installer);

        $this->post('/install/setup', $this->validPayload())
            ->assertStatus(500)
            ->assertSee('Installation failed. The details are in storage/logs/laravel.log.')
            ->assertDontSee('/srv/secret/path');
    }

    public function test_a_second_owner_is_never_created_even_past_the_checks(): void
    {
        User::factory()->create();

        $this->expectException(RuntimeException::class);

        app(Installer::class)->createOwner('Someone', 'someone@example.com', 'password-123');
    }

    public function test_an_unreadable_database_keeps_the_installer_closed(): void
    {
        // A configured database that errors is not a fresh install: fail
        // closed, and touch nothing.
        Schema::shouldReceive('hasTable')->andThrow(new RuntimeException('database is locked'));

        $this->get('/install')->assertStatus(503)->assertSee('installer stays closed');
        $this->post('/install/setup', $this->validPayload())->assertStatus(503);

        $this->assertFileDoesNotExist($this->envDir.'/.env');
    }
}
