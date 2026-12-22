<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Connections\Field;
use App\Services\EncryptedSetting;
use App\Services\Hooks;
use App\Services\Mail\BaseMailProvider;
use App\Services\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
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

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function connect(array $overrides = []): TestResponse
    {
        $values = $this->payload($overrides);

        return $this->put(route('mail.connect', $values['driver']), [
            'connection' => array_diff_key($values, ['driver' => 1, 'password' => 1]),
            'secret' => ['password' => $values['password']],
        ]);
    }

    public function test_guests_cannot_reach_mail_settings(): void
    {
        $this->connect()->assertRedirect('/login');
        $this->post('/settings/mail/test')->assertRedirect('/login');
    }

    public function test_saved_values_are_stored_with_an_encrypted_password_and_applied(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        $this->connect()
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/email#connection-smtp');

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

        $this->actingAs($user);
        $this->connect(['encryption' => 'ssl', 'port' => 465]);
        app(MailSettings::class)->apply();
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));

        $this->actingAs($user);
        $this->connect(['encryption' => 'none', 'port' => 25]);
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

    public function test_smtp_requires_host_and_port_and_validates_input(): void
    {
        $this->actingAs(User::factory()->create());
        $this->connect(['host' => '', 'port' => 70000, 'from_address' => 'nope'])
            ->assertSessionHasErrors(['host', 'port', 'from_address'], errorBag: 'connection-smtp');

        $this->assertFalse(app(MailSettings::class)->hasSaved());
    }

    public function test_password_is_kept_when_blank_replaced_or_removed_and_never_rendered(): void
    {
        $this->actingAs(User::factory()->create());
        $this->connect();

        $this->connect(['password' => '']);
        $this->assertSame(self::PASSWORD, app(EncryptedSetting::class)->get('mail.password'));

        $this->get('/settings/email')->assertOk()
            ->assertSee('Replace password')
            ->assertSee('smtp.example.test')
            ->assertDontSee(self::PASSWORD);

        $this->connect(['password' => 'replacement-value']);
        $this->assertSame('replacement-value', app(EncryptedSetting::class)->get('mail.password'));

        $this->delete(route('mail.disconnect', 'smtp'));
        $this->assertNull(app(EncryptedSetting::class)->get('mail.password'));
    }

    public function test_reset_removes_saved_settings(): void
    {
        $this->actingAs(User::factory()->create());
        $this->connect();

        $this->delete(route('mail.disconnect', 'smtp'))->assertRedirect('/settings/email#connection-smtp');

        $this->assertFalse(app(MailSettings::class)->hasSaved());
        $this->assertSame(0, Setting::query()->where('key', 'like', 'mail.%')->count());
    }

    public function test_a_provider_that_is_no_longer_offered_only_logs(): void
    {
        config(['mail.default' => 'array']);
        app(MailSettings::class)->activate('gone');

        app(MailSettings::class)->apply();

        $this->assertSame('log', config('mail.default'));
    }

    /**
     * @since 0.23.0
     */
    public function test_an_api_key_is_checked_and_its_transport_built(): void
    {
        $this->actingAs(User::factory()->create());
        Http::fake(['api.brevo.com/*' => Http::sequence()->push([], 401)->push([]), 'api.resend.com/*' => Http::response(['name' => 'restricted_api_key'], 401)]);
        $values = ['connection' => ['from_address' => 'docket@example.test'], 'secret' => ['key' => 'api-secret']];

        $this->put(route('mail.connect', 'brevo'), $values)->assertSessionHasErrors(['connection' => 'Brevo rejected the key.'], errorBag: 'connection-brevo');
        $this->assertFalse(app(MailSettings::class)->hasSaved());

        foreach (['brevo' => 'brevo+api', 'resend' => 'resend+api'] as $id => $transport) {
            $this->put(route('mail.connect', $id), $values)->assertSessionHasNoErrors();
            app(MailSettings::class)->apply();
            $this->assertStringStartsWith($transport, (string) Mail::mailer()->getSymfonyTransport());
        }

        // The rest are built, never used: no message leaves the test.
        $others = [
            'ses' => [['region' => 'eu-west-1'], ['key' => 'AKIATEST', 'secret' => 'shh'], 'ses-v2'],
            'mailgun' => [['domain' => 'mg.example.test', 'region' => 'eu'], ['key' => 'k'], 'mailgun+https://api.eu.mailgun.net'],
            'postmark' => [[], ['key' => 'k'], 'postmark+api'],
            'cloudflare' => [['account_id' => str_repeat('a', 32)], ['key' => 'k'], 'cloudflare'],
        ];
        Http::fake(['*' => Http::response([])]);

        foreach ($others as $id => [$plain, $secret, $transport]) {
            $this->put(route('mail.connect', $id), ['connection' => $plain + $values['connection'], 'secret' => $secret])->assertSessionHasNoErrors();
            app(MailSettings::class)->apply();
            $this->assertStringStartsWith($transport, (string) Mail::mailer()->getSymfonyTransport(), $id);
        }

        $this->assertStringNotContainsString('api-secret', (string) json_encode(Setting::query()->get()->toArray()));
    }

    /**
     * @since 0.23.0
     */
    public function test_a_provider_added_through_the_hook_gets_a_card_and_sends(): void
    {
        app(Hooks::class)->addFilter('docket.mail.providers', fn (array $providers): array => $providers + ['fake' => app(FakeMailProvider::class)]);
        $this->actingAs(User::factory()->create());
        $this->get('/settings/email')->assertSee('Fake post');

        $this->put(route('mail.connect', 'fake'), ['connection' => ['from_address' => 'docket@example.test'], 'secret' => ['key' => 'fake-secret']])->assertSessionHasNoErrors();
        $this->get('/settings/email')->assertSee('Needs attention');
        $this->post('/settings/mail/test', ['to' => 'someone@example.test'])->assertSessionHas('mail_test_status');

        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertSame('someone@example.test', $transport->messages()->sole()->getEnvelope()->getRecipients()[0]->getAddress());
        $this->get('/settings/email')->assertSee('Last successful test')->assertDontSee('Needs attention')->assertDontSee('fake-secret');
    }

    /**
     * @since 0.23.0
     */
    public function test_secrets_are_removed_from_errors(): void
    {
        app(EncryptedSetting::class)->set('mail.password', self::PASSWORD);
        app(MailSettings::class)->activate('smtp');
        $error = app(MailSettings::class)->scrub('Refused '.self::PASSWORD.' and '.base64_encode(self::PASSWORD));

        $this->assertSame('Refused [hidden] and [hidden]', $error);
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
        $this->actingAs($user);
        $this->connect(['host' => '127.0.0.1', 'port' => 1, 'encryption' => 'none']);

        $this->actingAs($user)->post('/settings/mail/test')
            ->assertSessionHas('mail_test_error')
            ->assertSessionMissing('mail_test_status');

        $this->assertStringNotContainsString(self::PASSWORD, (string) session('mail_test_error'));

        $this->actingAs($user)->get('/settings/email')->assertOk()->assertDontSee(self::PASSWORD);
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

        $this->actingAs(User::factory()->create())->get('/settings/email')->assertOk()
            ->assertSee('value="env-host.test"', false)->assertSee('value="ssl" selected', false);
        $this->get('/settings/email?preset=gmail')->assertSee('value="smtp.gmail.com"', false);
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
        config(['mail.mailers.sendmail.path' => '/bin/sh -bs -i']);

        $this->actingAs(User::factory()->create())
            ->put(route('mail.connect', 'sendmail'), ['connection' => ['from_address' => 'docket@example.test']])
            ->assertSessionHasNoErrors();

        config(['mail.default' => 'array']);
        app(MailSettings::class)->apply();

        $this->assertSame('sendmail', config('mail.default'));
        $this->assertSame('/bin/sh -bs -i', config('mail.mailers.sendmail.path'));
    }

    public function test_server_mail_is_rejected_when_the_server_has_no_sendmail(): void
    {
        $this->withoutSendmail();

        $this->actingAs(User::factory()->create())
            ->put(route('mail.connect', 'sendmail'), ['connection' => ['from_address' => 'docket@example.test']])
            ->assertNotFound();

        $this->assertFalse(app(MailSettings::class)->hasSaved());
    }

    public function test_settings_page_marks_server_mail_unavailable_when_sendmail_is_missing(): void
    {
        $this->withoutSendmail();

        $this->actingAs(User::factory()->create())->get('/settings/email')->assertOk()
            ->assertSee('Server mail (not available on this server)');
    }

    public function test_a_saved_server_mail_choice_falls_back_to_log_if_sendmail_disappears(): void
    {
        config(['mail.mailers.sendmail.path' => '/bin/sh -bs -i']);
        $this->actingAs(User::factory()->create())
            ->put(route('mail.connect', 'sendmail'), ['connection' => ['from_address' => 'docket@example.test']]);

        $this->withoutSendmail();
        app(MailSettings::class)->apply();

        $this->assertSame('log', config('mail.default'));
    }
}

class FakeMailProvider extends BaseMailProvider
{
    public function id(): string
    {
        return 'fake';
    }

    public function name(): string
    {
        return 'Fake post';
    }

    public function description(): string
    {
        return 'For tests.';
    }

    protected function ownFields(): array
    {
        return [Field::secret('key', 'Fake key')];
    }

    public function transport(): array
    {
        return ['transport' => 'array'];
    }
}
