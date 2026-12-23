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
    /** Name, host, fixed username (if the service has one), and what to sign in with. */
    private const PRESETS = [
        'brevo' => ['Brevo', 'smtp-relay.brevo.com', null, 'Use the SMTP login shown in Brevo, and an SMTP key (not an API key) as the password.'],
        'mailgun' => ['Mailgun', 'smtp.mailgun.org', null, 'Use the SMTP credentials of your sending domain. EU accounts use the host smtp.eu.mailgun.org.'],
        'postmark' => ['Postmark', 'smtp.postmarkapp.com', null, 'Use your server API token as both the username and the password.'],
        'ses' => ['Amazon SES', 'email-smtp.us-east-1.amazonaws.com', null, 'Create SMTP credentials in the SES console (not your AWS login), and put your own region in the host.'],
        'zoho' => ['Zoho Mail', 'smtp.zoho.com', null, 'Use your full Zoho address, with an app password if two-factor authentication is on. Paid business accounts use smtppro.zoho.com, and some regions differ: your account shows its server.'],
        'zeptomail' => ['Zoho CPaaS (formerly ZeptoMail)', 'smtp.zeptomail.com', 'emailapikey', 'Keep the username emailapikey. The password is the token from your Zoho CPaaS dashboard.'],
        'gmail' => ['Gmail', 'smtp.gmail.com', null, 'Use your Gmail address and an app password.'],
        'fastmail' => ['Fastmail', 'smtp.fastmail.com', null, 'Use your Fastmail address and an app password.'],
        'other' => ['Another service', '', null, 'Use the server, username and password your service or host gives you.'],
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
        return 'The server, username and password your service gives you.';
    }

    public function presets(): array
    {
        return array_map(fn (array $preset): string => $preset[0], self::PRESETS);
    }

    public function prefill(?string $preset): array
    {
        if (! isset(self::PRESETS[$preset])) {
            return [];
        }

        [, $host, $username] = self::PRESETS[$preset];

        return ['host' => $host, 'port' => '587', 'encryption' => 'tls'] + ($username === null ? [] : ['username' => $username]);
    }

    public function note(?string $preset): ?string
    {
        return self::PRESETS[$preset][3] ?? null;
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
