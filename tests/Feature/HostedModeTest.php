<?php

namespace Tests\Feature;

use App\Models\User;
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
        $this->get('/status')->assertNotFound();
    }

    public function test_the_installation_reset_is_not_found_before_sign_in_or_password_prompts(): void
    {
        config(['docket.hosted' => true]);

        $this->post('/tools/reset/installation')->assertNotFound();

        // Signed in, but without a recent password confirmation.
        $this->be(User::factory()->create());
        $this->post('/tools/reset/installation')->assertNotFound();
        $this->post('/tools/reset/content')->assertRedirect(route('password.confirm'));
    }

    public function test_server_settings_cannot_be_written_in_hosted_mode(): void
    {
        config(['docket.hosted' => true]);
        $this->actingAs(User::factory()->create());

        $this->patch('/settings', ['per_page' => 10, 'network_behind_cloudflare' => '1'])->assertNotFound();

        $this->assertDatabaseCount('settings', 0);
    }
}
