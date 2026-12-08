<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\BackupSettings;
use App\Services\EncryptedSetting;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_page_shows_api_tokens_without_obsolete_capture_setup(): void
    {
        config([
            'filesystems.disks.offsite.bucket' => 'docket-backups',
            'filesystems.disks.offsite.endpoint' => 'https://s3.eu-central-003.backblazeb2.com',
        ]);

        $response = $this->actingAs(User::factory()->create())->get('/settings');

        $response->assertOk();
        $response->assertSee('API tokens');
        $response->assertSee(route('capture.index'), false);
        $response->assertSee('does not need a token');
        $response->assertDontSee('Setting up the iOS Shortcut');
        $response->assertDontSee('Bearer &lt;token&gt;');
        $response->assertSee('id="images_convert_to_webp"', false)
            ->assertSee('name="images_webp_quality"', false);
        $response->assertSee('docket-backups @ https://s3.eu-central-003.backblazeb2.com');
        $response->assertDontSee(config('app.key'));
    }

    public function test_settings_save_with_the_field_names_a_browser_actually_submits(): void
    {
        // PHP converts dots to underscores in form data, so the request
        // arrives with fetch_timeout etc. The dotted names never reach the
        // server. This posts exactly what a browser would deliver.
        $this->actingAs(User::factory()->create())
            ->patch('/settings', $this->validSettingsPayload(['fetch_timeout' => '45', 'fetch_backoff' => '5, 50']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings');

        $this->assertSame(45, settings('fetch.timeout'));
        $this->assertSame([5, 50], settings('fetch.backoff'));
    }

    public function test_webp_conversion_setting_is_saved_as_a_boolean_with_a_quality_value(): void
    {
        $this->actingAs(User::factory()->create())
            ->patch('/settings', $this->validSettingsPayload([
                'images_convert_to_webp' => '1',
                'images_webp_quality' => '67',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings');

        $this->assertTrue(settings('images.convert_to_webp'));
        $this->assertSame(67, settings('images.webp_quality'));
    }

    public function test_cloudflare_api_token_is_encrypted_and_never_rendered_back(): void
    {
        $token = 'cloudflare-secret-token-value';
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/settings', $this->validSettingsPayload([
                'screenshots_cloudflare_account_id' => str_repeat('a', 32),
                'screenshots_cloudflare_api_token' => $token,
            ]))
            ->assertRedirect('/settings');

        $stored = Setting::query()->where('key', 'screenshots.cloudflare_api_token')->firstOrFail()->value;
        $this->assertNotSame($token, $stored['encrypted']);
        $this->assertSame($token, app(EncryptedSetting::class)->get('screenshots.cloudflare_api_token'));

        $this->actingAs($user)->get('/settings')->assertOk()->assertDontSee($token);
    }

    public function test_screenshot_settings_form_can_be_saved_without_the_general_settings_fields(): void
    {
        $this->actingAs(User::factory()->create())
            ->patch('/settings', [
                'screenshots_enabled' => '1',
                'screenshots_cloudflare_account_id' => str_repeat('a', 32),
                'screenshots_cloudflare_api_token' => 'short-token',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings');

        $this->assertTrue(settings('screenshots.enabled'));
        $this->assertSame(str_repeat('a', 32), settings('screenshots.cloudflare_account_id'));
        $this->assertSame('short-token', app(EncryptedSetting::class)->get('screenshots.cloudflare_api_token'));
    }

    public function test_general_settings_form_can_be_saved_without_screenshot_fields(): void
    {
        $this->actingAs(User::factory()->create())
            ->patch('/settings', $this->validSettingsPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings');

        $this->assertFalse(settings('screenshots.enabled'));
    }

    public function test_cloudflare_api_token_can_be_removed(): void
    {
        app(EncryptedSetting::class)->set('screenshots.cloudflare_api_token', 'secret-token');

        $this->actingAs(User::factory()->create())
            ->delete('/settings/cloudflare-token')
            ->assertRedirect('/settings');

        $this->assertNull(app(EncryptedSetting::class)->get('screenshots.cloudflare_api_token'));
    }

    public function test_backup_credentials_are_encrypted_saved_and_applied_to_runtime_config(): void
    {
        $accessKey = 'backup-access-key';
        $secretKey = 'backup-secret-key';
        $archivePassword = 'private-archive-password';
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/settings/backups', [
                'bucket' => 'docket-backups',
                'endpoint' => 'https://account.r2.cloudflarestorage.com',
                'region' => 'auto',
                'access_key_id' => $accessKey,
                'secret_access_key' => $secretKey,
                'archive_password' => $archivePassword,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings');

        foreach (['access_key_id' => $accessKey, 'secret_access_key' => $secretKey, 'archive_password' => $archivePassword] as $key => $value) {
            $stored = Setting::query()->where('key', 'backup.'.$key)->firstOrFail()->value;
            $this->assertNotSame($value, $stored['encrypted']);
            $this->assertSame($value, app(EncryptedSetting::class)->get('backup.'.$key));
        }

        app(BackupSettings::class)->apply();

        $this->assertSame('docket-backups', config('filesystems.disks.offsite.bucket'));
        $this->assertSame($accessKey, config('filesystems.disks.offsite.key'));
        $this->assertSame($secretKey, config('filesystems.disks.offsite.secret'));
        $this->assertSame($archivePassword, config('backup.backup.password'));

        $this->actingAs($user)->get('/settings')->assertOk()
            ->assertDontSee($accessKey)
            ->assertDontSee($secretKey)
            ->assertDontSee($archivePassword);
    }

    public function test_backup_settings_keep_saved_credentials_when_secret_fields_are_blank(): void
    {
        $user = User::factory()->create();
        app(EncryptedSetting::class)->set('backup.access_key_id', 'existing-access-key');
        app(EncryptedSetting::class)->set('backup.secret_access_key', 'existing-secret-key');
        app(BackupSettings::class)->apply();

        $this->actingAs($user)
            ->put('/settings/backups', [
                'bucket' => 'new-bucket',
                'endpoint' => 'https://account.r2.cloudflarestorage.com',
                'region' => 'auto',
                'access_key_id' => '',
                'secret_access_key' => '',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings');

        $this->assertSame('existing-access-key', app(EncryptedSetting::class)->get('backup.access_key_id'));
        $this->assertSame('existing-secret-key', app(EncryptedSetting::class)->get('backup.secret_access_key'));
        $this->assertSame('new-bucket', app(EncryptedSetting::class)->get('backup.bucket'));
    }

    public function test_invalid_backup_settings_do_not_flash_secrets_back_to_the_session(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->from('/settings')
            ->put('/settings/backups', [
                'bucket' => 'docket-backups',
                'endpoint' => 'http://localhost:9000',
                'region' => 'auto',
                'access_key_id' => 'submitted-access-key',
                'secret_access_key' => 'submitted-secret-key',
                'archive_password' => 'submitted-archive-password',
            ]);

        $response->assertSessionHasErrors(['endpoint']);
        $response->assertSessionMissing('_old_input.access_key_id');
        $response->assertSessionMissing('_old_input.secret_access_key');
        $response->assertSessionMissing('_old_input.archive_password');
    }

    public function test_backup_credentials_can_be_removed_without_affecting_environment_fallback(): void
    {
        config([
            'filesystems.disks.offsite.key' => 'environment-key',
            'filesystems.disks.offsite.secret' => 'environment-secret',
            'filesystems.disks.offsite.bucket' => 'environment-bucket',
        ]);
        app(EncryptedSetting::class)->set('backup.access_key_id', 'saved-key');
        app(EncryptedSetting::class)->set('backup.secret_access_key', 'saved-secret');
        app(EncryptedSetting::class)->set('backup.bucket', 'saved-bucket');

        $this->actingAs(User::factory()->create())
            ->delete('/settings/backups')
            ->assertRedirect('/settings');

        $this->assertNull(app(EncryptedSetting::class)->get('backup.access_key_id'));
        $this->assertNull(app(EncryptedSetting::class)->get('backup.secret_access_key'));
        $this->assertNull(app(EncryptedSetting::class)->get('backup.bucket'));
        $this->assertSame('environment-key', config('filesystems.disks.offsite.key'));
    }

    public function test_generic_settings_writer_also_encrypts_secret_fields(): void
    {
        $token = 'generic-settings-secret-token';

        app(Settings::class)->set('screenshots.cloudflare_api_token', $token);

        $stored = Setting::query()->where('key', 'screenshots.cloudflare_api_token')->firstOrFail()->value;
        $this->assertNotSame($token, $stored['encrypted']);
        $this->assertSame($token, app(EncryptedSetting::class)->get('screenshots.cloudflare_api_token'));
    }

    public function test_out_of_range_values_are_rejected(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->from('/settings')
            ->patch('/settings', $this->validSettingsPayload(['words_per_minute' => '0', 'fetch_backoff' => 'soon']));

        $response->assertSessionHasErrors(['words_per_minute', 'fetch_backoff']);
        $this->assertNull(Setting::where('key', 'words_per_minute')->first());
    }

    public function test_defaults_come_from_config_until_overridden(): void
    {
        config(['docket.per_page' => 17]);

        $this->assertSame(17, settings('per_page'));
    }

    /**
     * Every field the settings form submits, keyed by the underscore form
     * names PHP actually delivers, with defaults from config.
     *
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function validSettingsPayload(array $overrides = []): array
    {
        return array_merge([
            'words_per_minute' => (string) config('docket.words_per_minute'),
            'per_page' => (string) config('docket.per_page'),
            'fetch_timeout' => (string) config('docket.fetch.timeout'),
            'fetch_max_kb' => (string) config('docket.fetch.max_kb'),
            'fetch_tries' => (string) config('docket.fetch.tries'),
            'fetch_backoff' => implode(', ', config('docket.fetch.backoff')),
            'images_max_per_item' => (string) config('docket.images.max_per_item'),
            'images_convert_to_webp' => '0',
            'images_webp_quality' => (string) config('docket.images.webp_quality'),
            'screenshots_enabled' => '0',
            'offline_articles' => (string) config('docket.offline.articles'),
            'import_spacing_seconds' => (string) config('docket.import.spacing_seconds'),
        ], $overrides);
    }
}
