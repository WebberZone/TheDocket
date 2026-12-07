<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;

class MailSettings
{
    public const DRIVERS = ['log', 'smtp', 'sendmail'];

    public const ENCRYPTIONS = ['none', 'tls', 'ssl'];

    private const PLAIN = ['driver', 'host', 'port', 'encryption', 'username', 'from_address', 'from_name'];

    private const SENDMAIL_CANDIDATES = ['/usr/sbin/sendmail', '/usr/lib/sendmail', '/usr/bin/sendmail', '/usr/local/sbin/sendmail', '/usr/local/bin/sendmail'];

    /**
     * The sendmail binary this server provides, or null when mail cannot
     * be handed to the server (no binary, or process functions disabled).
     */
    public function sendmailBinary(): ?string
    {
        if (! function_exists('proc_open')) {
            return null;
        }

        $configured = strtok((string) config('mail.mailers.sendmail.path'), ' ');
        $candidates = array_values(array_unique(array_filter([$configured ?: null, ...self::SENDMAIL_CANDIDATES])));

        foreach ($candidates as $candidate) {
            if (@is_file($candidate) && @is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    public function hasSaved(): bool
    {
        return Setting::query()->where('key', 'mail.driver')->exists();
    }

    public function apply(): void
    {
        if (! $this->hasSaved()) {
            return;
        }

        $saved = $this->saved();
        $changes = ['mail.default' => $saved['driver']];

        if ($saved['driver'] === 'sendmail') {
            $binary = $this->sendmailBinary();
            $changes['mail.default'] = $binary === null ? 'log' : 'sendmail';
            if ($binary !== null) {
                $changes['mail.mailers.sendmail.path'] = $binary.' -bs -i';
            }
        }

        if ($saved['driver'] === 'smtp') {
            $encryption = $saved['encryption'];
            $changes['mail.mailers.smtp.host'] = $saved['host'];
            $changes['mail.mailers.smtp.port'] = (int) $saved['port'];
            $changes['mail.mailers.smtp.scheme'] = $encryption === 'ssl' ? 'smtps' : 'smtp';
            $changes['mail.mailers.smtp.auto_tls'] = $encryption !== 'none';
            $changes['mail.mailers.smtp.url'] = null;
            $changes['mail.mailers.smtp.username'] = filled($saved['username']) ? $saved['username'] : null;
            $changes['mail.mailers.smtp.password'] = app(EncryptedSetting::class)->get('mail.password');
        }

        if (filled($saved['from_address'])) {
            $changes['mail.from.address'] = $saved['from_address'];
        }

        if (filled($saved['from_name'])) {
            $changes['mail.from.name'] = $saved['from_name'];
        }

        Config::set($changes);
        Mail::purge();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        foreach (self::PLAIN as $name) {
            $value = $values[$name] ?? null;
            $value = is_string($value) ? trim($value) : $value;

            Setting::updateOrCreate(['key' => 'mail.'.$name], ['value' => $value === null ? '' : (string) $value]);
        }

        $encrypted = app(EncryptedSetting::class);

        if (filled($values['password'] ?? null)) {
            $encrypted->set('mail.password', (string) $values['password']);
        } elseif (filter_var($values['remove_password'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $encrypted->set('mail.password', null);
        }
    }

    public function reset(): void
    {
        Setting::query()->where('key', 'like', 'mail.%')->delete();
    }

    /**
     * The values to show on the form. The password is never included.
     *
     * @return array{driver: string, host: string, port: string, encryption: string, username: string, from_address: string, from_name: string, password_configured: bool, saved: bool}
     */
    public function form(): array
    {
        $saved = $this->hasSaved();
        $values = $saved ? $this->saved() : $this->fromConfig();

        return $values + [
            'password_configured' => $saved
                ? app(EncryptedSetting::class)->get('mail.password') !== null
                : filled(config('mail.mailers.smtp.password')),
            'saved' => $saved,
        ];
    }

    /**
     * @return array{driver: string, host: string, port: string, encryption: string, username: string, from_address: string, from_name: string}
     */
    private function saved(): array
    {
        $rows = Setting::query()->where('key', 'like', 'mail.%')->pluck('value', 'key')->all();
        $get = static fn (string $name): string => is_scalar($rows['mail.'.$name] ?? null) ? (string) $rows['mail.'.$name] : '';

        return [
            'driver' => in_array($get('driver'), self::DRIVERS, true) ? $get('driver') : 'log',
            'host' => $get('host'),
            'port' => $get('port'),
            'encryption' => in_array($get('encryption'), self::ENCRYPTIONS, true) ? $get('encryption') : 'tls',
            'username' => $get('username'),
            'from_address' => $get('from_address'),
            'from_name' => $get('from_name'),
        ];
    }

    /**
     * @return array{driver: string, host: string, port: string, encryption: string, username: string, from_address: string, from_name: string}
     */
    private function fromConfig(): array
    {
        $smtp = (array) config('mail.mailers.smtp', []);
        $scheme = (string) ($smtp['scheme'] ?? '');
        $port = (int) ($smtp['port'] ?? 587);

        return [
            'driver' => in_array(config('mail.default'), ['smtp', 'sendmail'], true) ? (string) config('mail.default') : 'log',
            'host' => (string) ($smtp['host'] ?? ''),
            'port' => (string) $port,
            'encryption' => $scheme === 'smtps' || $port === 465 ? 'ssl' : 'tls',
            'username' => (string) ($smtp['username'] ?? ''),
            'from_address' => (string) config('mail.from.address'),
            'from_name' => (string) config('mail.from.name'),
        ];
    }
}
