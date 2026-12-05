<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class InstallCommandTest extends TestCase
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

        $this->envDir = sys_get_temp_dir().'/docket-install-test-'.Str::random(8);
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

    private function envContents(): string
    {
        return (string) file_get_contents($this->envDir.'/.env');
    }

    public function test_installs_with_options(): void
    {
        $this->artisan('docket:install', [
            '--url' => 'https://docket.example.com',
            '--name' => 'Jane Doe',
            '--email' => 'jane@example.com',
            '--password' => 'super-secret-99',
            '--timezone' => 'UTC',
        ])->assertSuccessful();

        $user = User::query()->where('email', 'jane@example.com')->firstOrFail();
        $this->assertSame('Jane Doe', $user->name);
        $this->assertTrue(Hash::check('super-secret-99', $user->password));

        $this->assertTrue(Schema::hasTable('items'));

        $env = $this->envContents();
        $this->assertStringContainsString('APP_URL=https://docket.example.com', $env);
        // The owner's identity lives only in the database — no active
        // DOCKET_USER_* key is written (commented .env.example lines are
        // fine to carry through).
        $this->assertDoesNotMatchRegularExpression('/^DOCKET_USER_/m', $env);
        $this->assertMatchesRegularExpression('/^APP_KEY="?base64:/m', $env);
        $this->assertStringContainsString('APP_TIMEZONE=UTC', $env);
        $this->assertStringNotContainsString('super-secret-99', $env);
    }

    public function test_the_timezone_option_is_written_to_env(): void
    {
        $this->artisan('docket:install', [
            '--url' => 'https://docket.example.com',
            '--name' => 'Jane Doe',
            '--email' => 'jane@example.com',
            '--password' => 'super-secret-99',
            '--timezone' => 'Europe/Dublin',
        ])->assertSuccessful();

        $this->assertStringContainsString('APP_TIMEZONE=Europe/Dublin', $this->envContents());
    }

    public function test_a_non_local_install_writes_production_env_values(): void
    {
        $this->artisan('docket:install', [
            '--url' => 'https://docket.example.com',
            '--name' => 'Jane Doe',
            '--email' => 'jane@example.com',
            '--password' => 'super-secret-99',
            '--timezone' => 'UTC',
        ])->assertSuccessful();

        $env = $this->envContents();
        $this->assertMatchesRegularExpression('/^APP_ENV=production$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=false$/m', $env);
        $this->assertMatchesRegularExpression('/^LOG_LEVEL=warning$/m', $env);
        $this->assertMatchesRegularExpression('/^SESSION_SECURE_COOKIE=true$/m', $env);
    }

    public function test_a_local_install_keeps_the_developer_env_values(): void
    {
        $this->artisan('docket:install', [
            '--url' => 'http://localhost:8000',
            '--email' => 'jane@example.com',
            '--password' => 'super-secret-99',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $env = $this->envContents();
        $this->assertMatchesRegularExpression('/^APP_ENV=local$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=true$/m', $env);
        $this->assertDoesNotMatchRegularExpression('/^SESSION_SECURE_COOKIE=/m', $env);
    }

    public function test_a_local_development_domain_install_keeps_the_developer_env_values(): void
    {
        $this->artisan('docket:install', [
            '--url' => 'https://app.docket.test',
            '--email' => 'jane@example.com',
            '--password' => 'super-secret-99',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $env = $this->envContents();
        $this->assertMatchesRegularExpression('/^APP_ENV=local$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=true$/m', $env);
    }

    public function test_the_dev_flag_keeps_developer_env_values_on_a_remote_url(): void
    {
        $this->artisan('docket:install', [
            '--url' => 'https://docket.example.com',
            '--name' => 'Jane Doe',
            '--email' => 'jane@example.com',
            '--password' => 'super-secret-99',
            '--timezone' => 'UTC',
            '--dev' => true,
        ])->assertSuccessful();

        $env = $this->envContents();
        $this->assertMatchesRegularExpression('/^APP_ENV=local$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=true$/m', $env);
    }

    public function test_an_invalid_timezone_is_rejected(): void
    {
        $this->artisan('docket:install', [
            '--email' => 'jane@example.com',
            '--password' => 'super-secret-99',
            '--timezone' => 'Not/AZone',
            '--no-interaction' => true,
        ])->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_non_interactive_install_generates_a_password(): void
    {
        $this->artisan('docket:install', [
            '--email' => 'owner@example.com',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $user = User::query()->where('email', 'owner@example.com')->firstOrFail();
        // The fallback owner password must not be in play.
        $this->assertFalse(Hash::check('change-me-on-first-login', $user->password));
    }

    public function test_interactive_install_prompts_for_details(): void
    {
        $this->artisan('docket:install')
            ->expectsQuestion('What URL will Docket be served from?', 'https://docket.example.com')
            ->expectsQuestion('Your name', 'Sam Smith')
            ->expectsQuestion('Your email (used to log in)', 'sam@example.com')
            ->expectsQuestion('Timezone (e.g. Europe/London)', 'Europe/Lisbon')
            ->expectsQuestion('Choose a login password', 'another-secret-1')
            ->assertSuccessful();

        $user = User::query()->where('email', 'sam@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('another-secret-1', $user->password));
    }

    public function test_refuses_to_run_when_already_installed(): void
    {
        User::factory()->create();

        $this->artisan('docket:install', [
            '--email' => 'jane@example.com',
            '--password' => 'super-secret-99',
        ])->assertFailed();

        $this->assertSame(0, User::query()->where('email', 'jane@example.com')->count());
    }

    public function test_force_reruns_without_touching_existing_account(): void
    {
        $existing = User::factory()->create(['email' => 'jane@example.com']);
        $originalPassword = $existing->password;

        $this->artisan('docket:install', [
            '--url' => 'http://localhost',
            '--name' => 'Jane Doe',
            '--email' => 'jane@example.com',
            '--password' => 'a-brand-new-password',
            '--timezone' => 'UTC',
            '--force' => true,
        ])->assertSuccessful();

        $this->assertSame(1, User::query()->count());
        $this->assertSame($originalPassword, $existing->refresh()->password);
    }

    public function test_rejects_invalid_email(): void
    {
        $this->artisan('docket:install', [
            '--email' => 'not-an-email',
            '--password' => 'super-secret-99',
            '--no-interaction' => true,
        ])->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_rejects_short_password(): void
    {
        $this->artisan('docket:install', [
            '--email' => 'jane@example.com',
            '--password' => 'short',
            '--no-interaction' => true,
        ])->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_force_never_adds_a_second_account_under_another_email(): void
    {
        User::factory()->create(['email' => 'owner@example.com']);

        $this->artisan('docket:install', [
            '--url' => 'http://localhost',
            '--name' => 'Someone Else',
            '--email' => 'someone@example.com',
            '--password' => 'another-password-1',
            '--timezone' => 'UTC',
            '--force' => true,
        ])->assertFailed();

        $this->assertSame(['owner@example.com'], User::query()->pluck('email')->all());
        $this->assertStringNotContainsString('someone@example.com', $this->envContents());
    }

    public function test_installing_leaves_the_installed_marker(): void
    {
        $this->artisan('docket:install', [
            '--url' => 'http://localhost',
            '--email' => 'jane@example.com',
            '--password' => 'super-secret-99',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $this->assertFileExists($this->installState.'/installed');
    }
}
