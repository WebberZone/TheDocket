<?php

namespace App\Services\Mail;

use App\Services\Connections\Field;

/**
 * Brevo through its API.
 *
 * @since 0.23.0
 */
class Brevo extends BaseMailProvider
{
    public function id(): string
    {
        return 'brevo';
    }

    public function name(): string
    {
        return 'Brevo';
    }

    public function description(): string
    {
        return 'Send through Brevo with an API key.';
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

    public function check(array $values): array
    {
        $this->probe('https://api.brevo.com/v3/account', ['api-key' => (string) $values['key']]);

        return $values;
    }

    public function transport(): array
    {
        return ['transport' => 'docket-brevo', 'key' => $this->value('key')];
    }
}
