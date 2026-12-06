<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;

class BackupSettings
{
    private const KEYS = [
        'access_key_id' => 'filesystems.disks.offsite.key',
        'secret_access_key' => 'filesystems.disks.offsite.secret',
        'bucket' => 'filesystems.disks.offsite.bucket',
        'endpoint' => 'filesystems.disks.offsite.endpoint',
        'region' => 'filesystems.disks.offsite.region',
        'archive_password' => 'backup.backup.password',
    ];

    public function apply(): void
    {
        $changes = [];
        $encrypted = app(EncryptedSetting::class);

        foreach (self::KEYS as $key => $configPath) {
            $value = $encrypted->get('backup.'.$key);

            if ($value !== null) {
                $changes[$configPath] = $value;
            }
        }

        Config::set($changes);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        $key = filled($values['access_key_id'] ?? null)
            ? trim((string) $values['access_key_id'])
            : config('filesystems.disks.offsite.key');
        $secret = filled($values['secret_access_key'] ?? null)
            ? trim((string) $values['secret_access_key'])
            : config('filesystems.disks.offsite.secret');

        if (! filled($key) || ! filled($secret)) {
            throw ValidationException::withMessages([
                'access_key_id' => __('Enter an access key and secret key to set up backups.'),
                'secret_access_key' => __('Enter an access key and secret key to set up backups.'),
            ]);
        }

        $encrypted = app(EncryptedSetting::class);
        $stored = [
            'access_key_id' => $key,
            'secret_access_key' => $secret,
            'bucket' => trim((string) $values['bucket']),
            'endpoint' => rtrim(trim((string) $values['endpoint']), '/'),
            'region' => trim((string) $values['region']),
        ];

        foreach ($stored as $name => $value) {
            $encrypted->set('backup.'.$name, $value);
        }

        if (filled($values['archive_password'] ?? null)) {
            $encrypted->set('backup.archive_password', (string) $values['archive_password']);
        } elseif (filter_var($values['remove_archive_password'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $encrypted->set('backup.archive_password', null);
        }
    }

    public function remove(): void
    {
        $encrypted = app(EncryptedSetting::class);

        foreach (array_keys(self::KEYS) as $key) {
            $encrypted->set('backup.'.$key, null);
        }
    }

    /**
     * @return array{bucket: string, endpoint: string, region: string, access_key_configured: bool, secret_key_configured: bool, archive_password_configured: bool, configured: bool}
     */
    public function status(): array
    {
        $disk = config('filesystems.disks.offsite', []);
        $keyConfigured = filled($disk['key'] ?? null);
        $secretConfigured = filled($disk['secret'] ?? null);
        $bucket = (string) ($disk['bucket'] ?? '');
        $endpoint = (string) ($disk['endpoint'] ?? '');

        return [
            'bucket' => $bucket,
            'endpoint' => $endpoint,
            'region' => (string) ($disk['region'] ?? 'auto'),
            'access_key_configured' => $keyConfigured,
            'secret_key_configured' => $secretConfigured,
            'archive_password_configured' => filled(config('backup.backup.password')),
            'configured' => $keyConfigured && $secretConfigured && $bucket !== '',
        ];
    }
}
