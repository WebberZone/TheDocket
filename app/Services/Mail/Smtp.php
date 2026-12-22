<?php

namespace App\Services\Mail;

use App\Services\Connections\Field;

/**
 * Any email service's SMTP details.
 *
 * @since 0.23.0
 */
class Smtp extends BaseMailProvider
{
    private const PRESETS = [
        'brevo' => ['Brevo', 'smtp-relay.brevo.com'],
        'mailgun' => ['Mailgun', 'smtp.mailgun.org'],
        'postmark' => ['Postmark', 'smtp.postmarkapp.com'],
        'ses' => ['Amazon SES', 'email-smtp.us-east-1.amazonaws.com'],
        'gmail' => ['Gmail', 'smtp.gmail.com'],
        'fastmail' => ['Fastmail', 'smtp.fastmail.com'],
    ];

    public function id(): string
    {
        return 'smtp';
    }

    public function name(): string
    {
        return 'SMTP';
    }

    public function description(): string
    {
        return 'The details from your host or email service.';
    }

    public function presets(): array
    {
        return array_map(fn (array $preset): string => $preset[0], self::PRESETS);
    }

    public function prefill(?string $preset): array
    {
        return isset(self::PRESETS[$preset]) ? ['host' => self::PRESETS[$preset][1], 'port' => '587', 'encryption' => 'tls'] : [];
    }

    protected function ownFields(): array
    {
        $port = (int) config('mail.mailers.smtp.port', 587);

        return [
            new Field('host', 'SMTP host', rules: ['max:255', 'regex:/^[A-Za-z0-9.\-:\[\]]+$/'], help: 'For Amazon SES, use your own region.', default: (string) config('mail.mailers.smtp.host'), key: 'mail.host'),
            new Field('port', 'Port', 'number', rules: ['integer', 'between:1,65535'], help: 'Usually 587 with TLS, or 465 with SSL.', default: (string) $port, key: 'mail.port'),
            new Field('encryption', 'Encryption', 'select', options: ['tls' => 'TLS / STARTTLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None'],
                default: config('mail.mailers.smtp.scheme') === 'smtps' || $port === 465 ? 'ssl' : 'tls', key: 'mail.encryption'),
            new Field('username', 'Username', required: false, rules: ['max:255'], default: (string) config('mail.mailers.smtp.username'), key: 'mail.username'),
            new Field('password', 'Password', 'password', secret: true, required: false, help: 'Some services need an app password or SMTP key, not your login password.', key: 'mail.password'),
        ];
    }

    public function transport(): array
    {
        $encryption = $this->value('encryption') ?? 'tls';
        $username = $this->value('username');

        return [
            'host' => (string) $this->value('host'),
            'port' => (int) $this->value('port'),
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'auto_tls' => $encryption !== 'none',
            'url' => null,
            'username' => $username,
            'password' => $username === null ? null : $this->value('password'),
        ];
    }
}
