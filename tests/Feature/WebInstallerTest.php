<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Installer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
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

    public function test_requirements_page_renders_when_not_installed(): void
    {
        $this->get('/install')
            ->assertOk()
            ->assertSee('Welcome to the Docket installer')
            ->assertSee('PHP 8.3 or newer')
            ->assertSee('SQLite with full-text search (FTS5)')
            ->assertSee('Continue');
    }

    public function test_optional_note_only_shows_when_an_optional_check_fails(): void
    {
        $check = fn (bool $ok, bool $blocking): array => ['label' => 'Check', 'ok' => $ok, 'blocking' => $blocking, 'hint' => 'Hint'];
        $note = 'are optional and can be sorted';

        $this->view('install.requirements', ['checks' => [$check(true, true), $check(true, false)], 'canProceed' => true])
            ->assertDontSee($note);

        $this->view('install.requirements', ['checks' => [$check(true, true), $check(false, false)], 'canProceed' => true])
            ->assertSee($note);
    }

    public function test_setup_form_renders_when_not_installed(): void
    {
        $this->get('/install/setup')
            ->assertOk()
            ->assertSee('Set up Docket')
            ->assertDontSee('Seed starter categories');
    }

    public function test_installs_and_creates_the_owner(): void
    {
        $response = $this->post('/install/setup', $this->validPayload());

        $response->assertOk()->assertSee('Docket is installed');

        $user = User::query()->where('email', 'jane@example.com')->firstOrFail();
        $this->assertSame('Jane Doe', $user->name);
        $this->assertTrue(Hash::check('super-secret-99', $user->password));

        $this->assertSame(1, User::query()->count());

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

    public function test_a_non_local_install_writes_production_env_values(): void
    {
        $this->post('/install/setup', $this->validPayload())->assertOk();

        $env = (string) file_get_contents($this->envDir.'/.env');
        $this->assertMatchesRegularExpression('/^APP_ENV=production$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=false$/m', $env);
        $this->assertMatchesRegularExpression('/^LOG_LEVEL=warning$/m', $env);
        $this->assertMatchesRegularExpression('/^SESSION_SECURE_COOKIE=true$/m', $env);
    }

    public function test_a_local_install_keeps_the_developer_env_values(): void
    {
        $payload = $this->validPayload();
        $payload['url'] = 'http://localhost:8000';

        $this->post('/install/setup', $payload)->assertOk();

        $env = (string) file_get_contents($this->envDir.'/.env');
        $this->assertMatchesRegularExpression('/^APP_ENV=local$/m', $env);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=true$/m', $env);
        $this->assertDoesNotMatchRegularExpression('/^SESSION_SECURE_COOKIE=/m', $env);
    }

    public function test_an_invalid_timezone_is_rejected(): void
    {
        $payload = $this->validPayload();
        $payload['timezone'] = 'Mars/Olympus_Mons';

        $this->post('/install/setup', $payload)
            ->assertStatus(422)
            ->assertSee('Set up Docket');

        $this->assertSame(0, User::query()->count());
        $this->assertFileDoesNotExist($this->envDir.'/.env');
    }

    public function test_a_missing_timezone_is_rejected(): void
    {
        $payload = $this->validPayload();
        unset($payload['timezone']);

        $this->post('/install/setup', $payload)->assertStatus(422);

        $this->assertSame(0, User::query()->count());
    }

    public function test_the_setup_form_offers_a_timezone_select(): void
    {
        $this->get('/install/setup')
            ->assertOk()
            ->assertSee('name="timezone"', false)
            ->assertSee('Europe/London')
            ->assertSee('UTC');
    }

    public function test_the_completion_page_shows_the_cron_line(): void
    {
        $this->post('/install/setup', $this->validPayload())
            ->assertOk()
            ->assertSee('Docket is installed')
            ->assertSee('artisan schedule:run')
            ->assertSee(app(Installer::class)->cronLine());
    }

    public function test_invalid_email_re_renders_form_with_error(): void
    {
        $payload = $this->validPayload();
        $payload['email'] = 'not-an-email';

        $this->post('/install/setup', $payload)
            ->assertStatus(422)
            ->assertSee('Set up Docket');

        $this->assertSame(0, User::query()->count());
    }

    public function test_mismatched_password_confirmation_fails(): void
    {
        $payload = $this->validPayload();
        $payload['password_confirmation'] = 'something-else-9';

        $this->post('/install/setup', $payload)->assertStatus(422);

        $this->assertSame(0, User::query()->count());
    }

    public function test_installer_disabled_once_installed(): void
    {
        User::factory()->create();

        $this->get('/install')->assertRedirect(route('login'));
        $this->get('/install/setup')->assertRedirect(route('login'));
        $this->post('/install/setup', $this->validPayload())->assertRedirect(route('login'));

        $this->assertSame(0, User::query()->where('email', 'jane@example.com')->count());
    }

    public function test_wizard_links_are_relative_so_forced_https_cannot_break_them(): void
    {
        // Before .env exists the app defaults to APP_ENV=production, which
        // makes AppServiceProvider force https on every generated URL. The
        // wizard must therefore use relative paths, or a plain-http install
        // (local, or a server before certbot has run) posts into the void.
        URL::forceScheme('https');

        $this->get('/install')
            ->assertOk()
            ->assertSee('href="/install/setup"', false);

        $this->get('/install/setup')
            ->assertOk()
            ->assertSee('action="/install/setup"', false);
    }

    public function test_install_routes_do_not_require_csrf_or_session(): void
    {
        // POSTing with no CSRF token must not 419 — these routes run
        // outside the 'web' group because no session store exists yet.
        $this->post('/install/setup', [])->assertStatus(422);
    }

    public function test_the_setup_form_does_not_require_a_setup_code(): void
    {
        $this->get('/install/setup')
            ->assertOk()
            ->assertDontSee('setup_code')
            ->assertDontSee('Setup code');

    }

    public function test_installing_leaves_a_marker(): void
    {
        $this->post('/install/setup', $this->validPayload())->assertOk();

        $this->assertFileExists($this->installState.'/installed');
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

    public function test_an_install_through_cloudflare_turns_on_the_cloudflare_setting(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '172.70.1.1'])
            ->post('/install/setup', $this->validPayload())
            ->assertOk();

        $this->assertTrue((bool) settings('network.behind_cloudflare'));
    }

    public function test_the_setup_form_pre_ticks_cloudflare_only_when_reached_through_it(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '172.70.1.1'])
            ->get('/install/setup')
            ->assertOk()
            ->assertSee('name="behind_cloudflare" value="1" checked', false);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->get('/install/setup')
            ->assertOk()
            ->assertDontSee('name="behind_cloudflare" value="1" checked', false);
    }

    public function test_the_cloudflare_tick_box_decides_over_detection(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '172.70.1.1'])
            ->post('/install/setup', [...$this->validPayload(), 'behind_cloudflare' => '0'])
            ->assertOk();

        $this->assertFalse((bool) settings('network.behind_cloudflare'));
    }

    public function test_a_direct_install_leaves_the_cloudflare_setting_off(): void
    {
        $this->post('/install/setup', $this->validPayload())->assertOk();

        $this->assertFalse((bool) settings('network.behind_cloudflare'));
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
