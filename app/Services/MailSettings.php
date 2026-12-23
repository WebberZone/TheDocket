<?php

namespace App\Services;

use App\Models\Setting;
use App\Services\Connections\Field;
use App\Services\Mail\MailProviders;
use App\Support\DisplayDate;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;

/**
 * Which way of sending email is in use, applied over the server's
 * configuration. Its details are kept by its module.
 */
class MailSettings
{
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

    /**
     * @since 0.23.0
     */
    public function driver(): ?string
    {
        $driver = Setting::query()->where('key', 'mail.driver')->value('value');

        return is_string($driver) ? $driver : null;
    }

    /**
     * A saved choice that cannot send, or is no longer offered, only logs.
     */
    public function apply(): void
    {
        if (! $this->hasSaved()) {
            return;
        }

        $provider = app(MailProviders::class)->find((string) $this->driver());
        $transport = $provider?->connected() ? $provider->transport() : null;
        $changes = ['mail.default' => 'log'];

        if ($provider !== null && $transport !== null) {
            $name = $provider->mailer();
            $changes = [
                'mail.default' => $name,
                'mail.mailers.'.$name => $transport + (array) config('mail.mailers.'.$name, []) + ['transport' => $name],
            ];
        }

        foreach (['mail.from.address' => 'mail.from_address', 'mail.from.name' => 'mail.from_name'] as $config => $key) {
            $value = Setting::query()->where('key', $key)->value('value');

            if (is_string($value) && $value !== '') {
                $changes[$config] = $value;
            }
        }

        Config::set($changes);
        Mail::purge();
    }

    /**
     * Put a provider into use. It has not been tested with these details.
     *
     * @since 0.23.0
     */
    public function activate(string $driver): void
    {
        Setting::query()->updateOrCreate(['key' => 'mail.driver'], ['value' => $driver]);
        Setting::query()->where('key', 'mail.tested')->delete();
    }

    public function reset(): void
    {
        Setting::query()->where('key', 'like', 'mail.%')->delete();
    }

    /**
     * The last test email that was accepted with the current details.
     *
     * @since 0.23.0
     *
     * @return array{at: string, to: string}|null
     */
    public function tested(): ?array
    {
        $value = Setting::query()->where('key', 'mail.tested')->value('value');

        return isset($value['at'], $value['to']) ? $value : null;
    }

    /**
     * @since 0.23.0
     */
    public function markTested(string $to): void
    {
        if ($this->hasSaved()) {
            Setting::query()->updateOrCreate(['key' => 'mail.tested'], ['value' => ['at' => DisplayDate::time(now()), 'to' => $to]]);
        }
    }

    /**
     * An error from the mail service, safe to show: no key or password, plain
     * or encoded.
     *
     * @since 0.23.0
     */
    public function scrub(string $message): string
    {
        $secrets = [(string) config('mail.mailers.smtp.password')];
        $provider = app(MailProviders::class)->find((string) $this->driver());

        if ($provider !== null) {
            foreach (array_filter($provider->fields(), fn (Field $field): bool => $field->secret) as $field) {
                $secrets[] = (string) $provider->value($field->name);
            }
        }

        $username = (string) config('mail.mailers.smtp.username');

        foreach (array_filter($secrets, fn (string $secret): bool => $secret !== '') as $secret) {
            $message = str_replace([
                $secret,
                rawurlencode($secret),
                urlencode($secret),
                base64_encode($secret),
                base64_encode('api:'.$secret),
                base64_encode("\0{$username}\0{$secret}"),
                base64_encode("{$username}:{$secret}"),
            ], '[hidden]', $message);
        }

        return mb_substr($message, 0, 300);
    }
}
