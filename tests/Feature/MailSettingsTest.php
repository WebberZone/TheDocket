<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\EncryptedSetting;
use App\Services\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_a_service_preset_fills_the_form_and_says_what_to_sign_in_with(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $this->get('/settings/email?preset=zeptomail')->assertOk()
            ->assertSeeInOrder(['SMTP', 'API key'])
            ->assertSee('value="smtp.zeptomail.com"', false)
            ->assertSee('value="emailapikey"', false)
            ->assertSee('Zoho CPaaS (formerly ZeptoMail)')
            ->assertSee('token from your Zoho CPaaS dashboard');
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
    public function test_secrets_are_removed_from_errors(): void
    {
        app(EncryptedSetting::class)->set('mail.password', self::PASSWORD);
        app(MailSettings::class)->activate('smtp');
        $error = app(MailSettings::class)->scrub('Refused '.self::PASSWORD.' and '.base64_encode(self::PASSWORD));

        $this->assertSame('Refused [hidden] and [hidden]', $error);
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
}
