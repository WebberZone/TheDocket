<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\BackupSettings;
use App\Services\EncryptedSetting;
use App\Services\Hooks;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_save_with_the_field_names_a_browser_actually_submits(): void
    {
        // PHP converts dots to underscores in form data, so the request
        // arrives with fetch_timeout etc. The dotted names never reach the
        // server. This posts exactly what a browser would deliver.
        $this->actingAs(User::factory()->create())
            ->patch('/settings', [
                'fetch_timeout' => '45',
                'fetch_backoff' => '5, 50',
                'images_convert_to_webp' => '1',
                'images_webp_quality' => '67',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/fetching');

        $this->assertSame(45, settings('fetch.timeout'));
        $this->assertSame([5, 50], settings('fetch.backoff'));
        $this->assertTrue(settings('images.convert_to_webp'));
        $this->assertSame(67, settings('images.webp_quality'));
        $this->assertFalse(settings('screenshots.enabled'));
    }

    public function test_cloudflare_api_token_is_encrypted_and_never_rendered_back(): void
    {
        app(Settings::class)->set('screenshots.enabled', true);
        $token = 'cloudflare-secret-token-value';
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/settings', [
                'screenshots_cloudflare_account_id' => str_repeat('a', 32),
                'screenshots_cloudflare_api_token' => $token,
            ])
            ->assertRedirect('/settings/screenshots');

        $stored = Setting::query()->where('key', 'screenshots.cloudflare_api_token')->firstOrFail()->value;
        $this->assertNotSame($token, $stored['encrypted']);
        $this->assertSame($token, app(EncryptedSetting::class)->get('screenshots.cloudflare_api_token'));

        $this->actingAs($user)->get('/settings/screenshots')->assertOk()->assertDontSee($token);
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
                'day' => '0',
                'hour' => '0',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/backups');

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

        // Weekly on Sunday at midnight: cleaning starts on Saturday, and the check follows six hours later.
        $this->assertSame(['30 23 * * 6', '0 0 * * 0', '0 6 * * 0'], array_map(BackupSettings::cron(...), [-30, 0, 360]));
        $this->assertSame(7, config('backup.monitor_backups')[0]['health_checks'][MaximumAgeInDays::class]);

        $this->actingAs($user)->get('/settings/backups')->assertOk()
            ->assertDontSee($accessKey)
            ->assertDontSee($secretKey)
            ->assertDontSee($archivePassword);
    }

    public function test_invalid_backup_settings_do_not_flash_secrets_back_to_the_session(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->from('/settings/backups')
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

    public function test_generic_settings_writer_also_encrypts_secret_fields(): void
    {
        $token = 'generic-settings-secret-token';

        app(Settings::class)->set('screenshots.cloudflare_api_token', $token);

        $stored = Setting::query()->where('key', 'screenshots.cloudflare_api_token')->firstOrFail()->value;
        $this->assertNotSame($token, $stored['encrypted']);
        $this->assertSame($token, app(EncryptedSetting::class)->get('screenshots.cloudflare_api_token'));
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
            ->assertRedirect('/settings/backups');

        $this->assertSame('existing-access-key', app(EncryptedSetting::class)->get('backup.access_key_id'));
        $this->assertSame('existing-secret-key', app(EncryptedSetting::class)->get('backup.secret_access_key'));
        $this->assertSame('new-bucket', app(EncryptedSetting::class)->get('backup.bucket'));
        $this->assertSame('0 2 * * *', BackupSettings::cron());
    }

    public function test_hosted_always_converts_to_webp_whatever_is_stored_or_sent(): void
    {
        Setting::query()->create(['key' => 'images.convert_to_webp', 'value' => false]);
        config(['docket.hosted' => true]);
        app(Hooks::class)->addFilter('docket.permissions', fn (array $names): array => [...$names, 'manage-fetching']);
        $this->actingAs(User::factory()->create());

        $this->assertTrue(settings('images.convert_to_webp'));
        $this->get('/settings/fetching')->assertOk()->assertDontSee('images_convert_to_webp')->assertDontSee('images_webp_quality');
        $this->patch('/settings', ['images_convert_to_webp' => '0'])->assertNotFound();
        $this->patch('/settings', ['images_webp_quality' => '50'])->assertNotFound();
    }
}
