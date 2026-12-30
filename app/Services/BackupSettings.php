<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\DisplayDate;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;

class BackupSettings
{
    public const DEFAULT_HOUR = 2;

    private const SCHEDULE = 'backup.schedule';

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
        $changes = [
            'backup.backup.source.files.include' => array_values(array_filter(
                (array) config('backup.backup.source.files.include'),
                fn (string $path): bool => ! in_array($path, [base_path('addons'), storage_path('app/addon-state')], true) || is_dir($path),
            )),
        ];
        $encrypted = app(EncryptedSetting::class);

        foreach (self::KEYS as $key => $configPath) {
            $value = $encrypted->get('backup.'.$key);

            if ($value !== null) {
                $changes[$configPath] = $value;
            }
        }

        ['day' => $day, 'hour' => $hour] = $this->schedule();
        $changes['docket.backup'] = ['day' => $day, 'hour' => $hour, 'timezone' => DisplayDate::zone()];

        // The check runs six hours after each backup, so a missed one is always older than this.
        foreach (array_keys((array) config('backup.monitor_backups')) as $index) {
            $changes["backup.monitor_backups.{$index}.health_checks.".MaximumAgeInDays::class] = $day === null ? 1 : 7;
        }

        Config::set($changes);
    }

    /**
     * When backups run: every day, or on one day of the week (0 is Sunday).
     *
     * @since 0.23.0
     *
     * @return array{day: int|null, hour: int}
     */
    public function schedule(): array
    {
        $value = Setting::query()->where('key', self::SCHEDULE)->value('value');
        $value = is_array($value) ? $value : [];
        $day = $value['day'] ?? null;
        $hour = $value['hour'] ?? null;

        return [
            'day' => is_int($day) && $day >= 0 && $day <= 6 ? $day : null,
            'hour' => is_int($hour) && $hour >= 0 && $hour <= 23 ? $hour : self::DEFAULT_HOUR,
        ];
    }

    /**
     * The cron expression for a task so many minutes before or after the backup.
     *
     * @since 0.23.0
     */
    public static function cron(int $minutes = 0): string
    {
        $day = config('docket.backup.day');
        $at = (int) config('docket.backup.hour') * 60 + $minutes;
        $shift = (int) floor($at / 1440);
        $at -= $shift * 1440;

        return sprintf('%d %d * * %s', $at % 60, intdiv($at, 60), $day === null ? '*' : ((int) $day + $shift + 7) % 7);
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

        if (isset($values['day'], $values['hour'])) {
            Setting::query()->updateOrCreate(['key' => self::SCHEDULE], ['value' => [
                'day' => $values['day'] === 'daily' ? null : (int) $values['day'],
                'hour' => (int) $values['hour'],
            ]]);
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
     * @return array{bucket: string, endpoint: string, region: string, access_key_configured: bool, secret_key_configured: bool, archive_password_configured: bool, configured: bool, day: int|null, hour: int}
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
            ...$this->schedule(),
        ];
    }
}
