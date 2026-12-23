<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Export\Preferences;
use App\Services\Hooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HostedModeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function serverRoutes(): array
    {
        $token = str_repeat('a', 40);

        return [
            'installer' => ['get', '/install'],
            'installer setup' => ['post', '/install/setup'],
            'update status' => ['get', "/tools/updates/status/{$token}"],
            'update start' => ['post', "/tools/updates/run/{$token}/start"],
            'update finish' => ['post', "/tools/updates/run/{$token}/finish"],
            'update check' => ['post', '/tools/updates/check'],
            'update history' => ['get', '/tools/updates/history'],
            'update install' => ['post', '/tools/updates/install'],
            'update progress' => ['get', '/tools/updates/progress'],
            'update finished' => ['get', '/tools/updates/finished'],
            'email settings' => ['get', '/settings/email'],
            'backup settings' => ['get', '/settings/backups'],
            'server settings' => ['get', '/settings/server'],
            'save mail' => ['put', '/connections/mail/smtp'],
            'reset mail' => ['delete', '/connections/mail/smtp'],
            'test mail' => ['post', '/settings/mail/test'],
            'save backups' => ['put', '/settings/backups'],
            'remove backups' => ['delete', '/settings/backups'],
            'cron token' => ['post', '/settings/cron-token'],
            'web cron' => ['get', "/api/cron/{$token}"],
            'status' => ['get', '/status'],
            'migrate tool' => ['post', '/tools/migrate'],
            'clear cache tool' => ['post', '/tools/clear-cache'],
            'backup tool' => ['post', '/tools/backup-run'],
            'reset installation' => ['post', '/tools/reset/installation'],
        ];
    }

    public function test_server_routes_are_not_found_in_hosted_mode(): void
    {
        foreach (self::serverRoutes() as $case => [$method, $path]) {
            config(['docket.hosted' => true]);

            $this->actingAs(User::factory()->create())->{$method}($path)->assertNotFound();
        }
    }

    public function test_a_hidden_route_is_not_found_before_any_sign_in_prompt(): void
    {
        config(['docket.hosted' => true]);

        $this->put('/connections/mail/smtp')->assertNotFound();
        // A screen guarded by permission asks a guest to sign in first.
        $this->get('/status')->assertRedirect(route('login'));
    }

    public function test_the_installation_reset_is_not_found_before_sign_in_or_password_prompts(): void
    {
        config(['docket.hosted' => true]);

        $this->post('/tools/reset/installation')->assertNotFound();

        // Signed in, but without a recent password confirmation.
        $this->be(User::factory()->create());
        $this->post('/tools/reset/installation')->assertNotFound();
        // Without the Tools permission the content reset is not there either.
        $this->post('/tools/reset/content')->assertNotFound();

        app(Hooks::class)->addFilter('docket.permissions', fn (array $names): array => [...$names, 'run-tools', 'manage-server']);
        $this->post('/tools/reset/content')->assertRedirect(route('password.confirm'));
        $this->post('/tools/reset/installation')->assertNotFound();
    }

    public function test_server_settings_cannot_be_written_in_hosted_mode(): void
    {
        config(['docket.hosted' => true]);
        $this->actingAs(User::factory()->create());

        $this->patch('/settings', ['per_page' => 10, 'network_behind_cloudflare' => '1'])->assertNotFound();

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_a_hosted_customer_sees_and_changes_nothing_of_the_operators(): void
    {
        config(['docket.hosted' => true]);
        $this->actingAs(User::factory()->create());

        foreach (['/status', '/tools', '/settings/fetching'] as $path) {
            $this->get($path)->assertNotFound();
        }

        $this->get('/')->assertOk()->assertDontSee('System health')->assertDontSee(route('status'))->assertDontSee(route('tools.index'));
        $this->get('/settings/reading')->assertDontSee('/settings/fetching');
        $this->patch('/settings', ['per_page' => 10, 'feeds_max' => 9000])->assertNotFound();
        // A restore of settings.json writes nothing of the operator's either.
        config(['docket.hosted_features' => ['feeds']]);
        app(Preferences::class)->restore('fetch.tries', 7);
        app(Preferences::class)->restore('feeds.max', 9000);
        $this->assertDatabaseCount('settings', 0);

        // The same calls do write once the permission is held.
        app(Hooks::class)->addFilter('docket.permissions', fn (array $names): array => [...$names, 'manage-fetching']);
        app(Preferences::class)->restore('fetch.tries', 7);
        app(Preferences::class)->restore('feeds.max', 9000);
        $this->assertDatabaseCount('settings', 2);
    }

    public function test_an_operator_granted_by_the_filter_gets_status_tools_and_fetching_only(): void
    {
        config(['docket.hosted' => true]);
        $operator = User::factory()->create();
        app(Hooks::class)->addFilter('docket.permissions', fn (array $names, User $user): array => $user->is($operator)
            ? [...$names, 'view-status', 'run-tools', 'manage-fetching', 'install-updates', 'manage-server'] : $names);
        $this->actingAs($operator);

        $this->get('/status')->assertOk()->assertDontSee('Off-site backup')->assertDontSee('Fetch queue');
        $this->get('/tools')->assertOk()->assertDontSee('tools/updates/check')->assertDontSee('RESET INSTALLATION');
        $this->get('/settings/fetching')->assertOk();
        $this->patch('/settings', ['fetch_tries' => 2])->assertRedirect();

        foreach (['/settings/email', '/settings/backups', '/settings/server', '/tools/updates/history'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_a_self_hosted_owner_holds_every_permission_and_a_guest_none(): void
    {
        $owner = User::factory()->create();

        foreach (Permission::cases() as $permission) {
            $this->assertTrue($owner->can($permission->value));
        }

        $this->get('/status')->assertRedirect(route('login'));
        $this->assertFalse($owner->can('an-unknown-name'));
    }
}
