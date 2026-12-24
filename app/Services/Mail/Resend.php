<?php

namespace App\Services\Mail;

use App\Services\Connections\Field;

/**
 * Resend through its API.
 *
 * @since 0.23.0
 */
class Resend extends BaseMailProvider
{
    public function id(): string
    {
        return 'resend';
    }

    public function name(): string
    {
        return 'Resend';
    }

    public function description(): string
    {
        return 'Send through Resend with an API key.';
    }

    public function beta(): bool
    {
        return true;
    }

    protected function ownFields(): array
    {
        return [Field::secret('key', 'API key')];
    }

    protected function checked(): bool
    {
        return true;
    }

    // A key that may only send is refused here by name, which still shows it is real.
    public function check(array $values): array
    {
        $this->probe('https://api.resend.com/domains', ['Authorization' => 'Bearer '.$values['key']], ['restricted_api_key']);

        return $values;
    }

    public function transport(): array
    {
        return ['transport' => 'docket-resend', 'key' => $this->value('key')];
    }
}
