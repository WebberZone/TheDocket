<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\EncryptedSetting;
use App\Services\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'smtp-secret-value';

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'driver' => 'smtp',
            'host' => 'smtp.example.test',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'mailer-user',
            'password' => self::PASSWORD,
            'from_address' => 'docket@example.test',
            'from_name' => 'My Docket',
        ], $overrides);
    }

    public function test_guests_cannot_reach_mail_settings(): void
    {
        $this->put('/settings/mail', $this->payload())->assertRedirect('/login');
        $this->post('/settings/mail/test')->assertRedirect('/login');
    }

    public function test_saved_values_are_stored_with_an_encrypted_password_and_applied(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/settings/mail', $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings');

        $stored = Setting::query()->where('key', 'mail.password')->firstOrFail()->value;
        $this->assertNotSame(self::PASSWORD, $stored['encrypted']);
        $this->assertSame(self::PASSWORD, app(EncryptedSetting::class)->get('mail.password'));
        $this->assertSame(0, Setting::query()->where('key', '!=', 'mail.password')->get()->filter(fn ($row) => str_contains((string) json_encode($row->value), self::PASSWORD))->count());

        app(MailSettings::class)->apply();

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.example.test', config('mail.mailers.smtp.host'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertTrue(config('mail.mailers.smtp.auto_tls'));
        $this->assertSame('mailer-user', config('mail.mailers.smtp.username'));
        $this->assertSame(self::PASSWORD, config('mail.mailers.smtp.password'));
        $this->assertSame('docket@example.test', config('mail.from.address'));
        $this->assertSame('My Docket', config('mail.from.name'));
    }

    public function test_encryption_choices_map_to_transport_options(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/settings/mail', $this->payload(['encryption' => 'ssl', 'port' => 465]));
        app(MailSettings::class)->apply();
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));

        $this->actingAs($user)->put('/settings/mail', $this->payload(['encryption' => 'none', 'port' => 25]));
        app(MailSettings::class)->apply();
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertFalse(config('mail.mailers.smtp.auto_tls'));
    }

    public function test_nothing_saved_leaves_env_configuration_untouched(): void
    {
        config(['mail.default' => 'array', 'mail.from.address' => 'env@example.test']);

        app(MailSettings::class)->apply();

        $this->assertSame('array', config('mail.default'));
        $this->assertSame('env@example.test', config('mail.from.address'));
    }

    public function test_log_driver_can_be_saved_without_smtp_details(): void
    {
        $this->actingAs(User::factory()->create())
            ->put('/settings/mail', ['driver' => 'log', 'encryption' => 'tls', 'from_address' => 'docket@example.test'])
            ->assertSessionHasNoErrors();

        app(MailSettings::class)->apply();

        $this->assertSame('log', config('mail.default'));
    }

    public function test_smtp_requires_host_and_port_and_validates_input(): void
    {
        $this->actingAs(User::factory()->create())
            ->put('/settings/mail', $this->payload(['host' => '', 'port' => 70000, 'from_address' => 'nope']))
            ->assertSessionHasErrors(['host', 'port', 'from_address']);

        $this->assertFalse(app(MailSettings::class)->hasSaved());
    }

    public function test_password_is_kept_when_blank_replaced_or_removed_and_never_rendered(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/settings/mail', $this->payload());

        $this->actingAs($user)->put('/settings/mail', $this->payload(['password' => '']));
        $this->assertSame(self::PASSWORD, app(EncryptedSetting::class)->get('mail.password'));

        $page = $this->actingAs($user)->get('/settings')->assertOk()
            ->assertSee('A password is saved.')
            ->assertDontSee(self::PASSWORD);
        $page->assertSee('smtp.example.test');

        $this->actingAs($user)->put('/settings/mail', $this->payload(['password' => 'replacement-value']));
        $this->assertSame('replacement-value', app(EncryptedSetting::class)->get('mail.password'));

        $this->actingAs($user)->put('/settings/mail', $this->payload(['password' => '', 'remove_password' => '1']));
        $this->assertNull(app(EncryptedSetting::class)->get('mail.password'));
    }

    public function test_reset_removes_saved_settings(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/settings/mail', $this->payload());

        $this->actingAs($user)->delete('/settings/mail')->assertRedirect('/settings');

        $this->assertFalse(app(MailSettings::class)->hasSaved());
        $this->assertSame(0, Setting::query()->where('key', 'like', 'mail.%')->count());
    }

    public function test_test_email_is_sent_to_the_logged_in_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/settings/mail/test')
            ->assertSessionHas('mail_test_status')
            ->assertSessionMissing('mail_test_error');

        $this->assertStringContainsString($user->email, session('mail_test_status'));
    }

    public function test_test_email_reports_a_friendly_error_without_leaking_the_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/settings/mail', $this->payload(['host' => '127.0.0.1', 'port' => 1, 'encryption' => 'none']));

        $this->actingAs($user)->post('/settings/mail/test')
            ->assertSessionHas('mail_test_error')
            ->assertSessionMissing('mail_test_status');

        $this->assertStringNotContainsString(self::PASSWORD, (string) session('mail_test_error'));

        $this->actingAs($user)->get('/settings')->assertOk()->assertDontSee(self::PASSWORD);
    }

    public function test_test_email_explains_when_the_log_driver_is_active(): void
    {
        config(['mail.default' => 'log']);

        $this->actingAs(User::factory()->create())->post('/settings/mail/test')
            ->assertSessionHas('mail_test_error');
    }

    public function test_form_defaults_come_from_environment_config_when_nothing_is_saved(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'env-host.test', 'mail.mailers.smtp.port' => 465]);

        $form = app(MailSettings::class)->form();

        $this->assertSame('env-host.test', $form['host']);
        $this->assertSame('ssl', $form['encryption']);
        $this->assertFalse($form['saved']);
    }

    private function withoutSendmail(): void
    {
        $this->app->instance(MailSettings::class, new class() extends MailSettings
        {
            public function sendmailBinary(): ?string
            {
                return null;
            }
        });
    }

    public function test_server_mail_uses_the_detected_sendmail_binary(): void
    {
        config(['mail.mailers.sendmail.path' => PHP_BINARY.' -bs -i']);

        $this->actingAs(User::factory()->create())
            ->put('/settings/mail', ['driver' => 'sendmail', 'encryption' => 'tls', 'from_address' => 'docket@example.test'])
            ->assertSessionHasNoErrors();

        config(['mail.mailers.sendmail.path' => '/nonexistent/sendmail -bs -i']);
        app(MailSettings::class)->apply();

        $this->assertSame('sendmail', config('mail.default'));
        $this->assertStringEndsWith(' -bs -i', config('mail.mailers.sendmail.path'));
        $this->assertNotNull(app(MailSettings::class)->sendmailBinary());
    }

    public function test_server_mail_is_rejected_when_the_server_has_no_sendmail(): void
    {
        $this->withoutSendmail();

        $this->actingAs(User::factory()->create())
            ->put('/settings/mail', ['driver' => 'sendmail', 'encryption' => 'tls', 'from_address' => 'docket@example.test'])
            ->assertSessionHasErrors('driver');

        $this->assertFalse(app(MailSettings::class)->hasSaved());
    }

    public function test_settings_page_marks_server_mail_unavailable_when_sendmail_is_missing(): void
    {
        $this->withoutSendmail();

        $this->actingAs(User::factory()->create())->get('/settings')->assertOk()
            ->assertSee('Server mail (not available on this server)');
    }

    public function test_a_saved_server_mail_choice_falls_back_to_log_if_sendmail_disappears(): void
    {
        config(['mail.mailers.sendmail.path' => PHP_BINARY.' -bs -i']);
        $this->actingAs(User::factory()->create())
            ->put('/settings/mail', ['driver' => 'sendmail', 'encryption' => 'tls', 'from_address' => 'docket@example.test']);

        $this->withoutSendmail();
        app(MailSettings::class)->apply();

        $this->assertSame('log', config('mail.default'));
    }
}
