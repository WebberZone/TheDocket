<?php

namespace App\Services\Mail;

use App\Services\Connections\Field;

/**
 * Mailgun through its API, in either region.
 *
 * @since 0.23.0
 */
class Mailgun extends BaseMailProvider
{
    private const HOSTS = ['us' => 'api.mailgun.net', 'eu' => 'api.eu.mailgun.net'];

    public function id(): string
    {
        return 'mailgun';
    }

    public function name(): string
    {
        return 'Mailgun';
    }

    public function description(): string
    {
        return 'Send through Mailgun with an API key.';
    }

    public function beta(): bool
    {
        return true;
    }

    protected function ownFields(): array
    {
        return [
            new Field('domain', 'Sending domain', rules: ['max:253', 'regex:/^[A-Za-z0-9.\-]+$/']),
            new Field('region', 'Region', 'select', options: ['us' => 'United States', 'eu' => 'Europe'], default: 'us'),
            Field::secret('key', 'API key', 'An account API key: a key that can only send cannot be checked.'),
        ];
    }

    protected function checked(): bool
    {
        return true;
    }

    public function check(array $values): array
    {
        $this->probe('https://'.self::HOSTS[$values['region']].'/v3/domains/'.rawurlencode((string) $values['domain']), ['Authorization' => 'Basic '.base64_encode('api:'.$values['key'])]);

        return $values;
    }

    public function transport(): array
    {
        return [
            'domain' => $this->value('domain'),
            'secret' => $this->value('key'),
            'endpoint' => self::HOSTS[$this->value('region')] ?? self::HOSTS['us'],
            'client' => ['max_redirects' => 0, 'timeout' => 30],
        ];
    }
}
