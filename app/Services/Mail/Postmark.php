<?php

namespace App\Services\Mail;

use App\Services\Connections\Field;

/**
 * Postmark through its API.
 *
 * @since 0.23.0
 */
class Postmark extends BaseMailProvider
{
    public function id(): string
    {
        return 'postmark';
    }

    public function name(): string
    {
        return 'Postmark';
    }

    public function description(): string
    {
        return 'Send through Postmark with a server token.';
    }

    public function beta(): bool
    {
        return true;
    }

    protected function ownFields(): array
    {
        return [Field::secret('key', 'Server token')];
    }

    protected function checked(): bool
    {
        return true;
    }

    public function check(array $values): array
    {
        $this->probe('https://api.postmarkapp.com/server', ['X-Postmark-Server-Token' => (string) $values['key']]);

        return $values;
    }

    public function transport(): array
    {
        return ['token' => $this->value('key'), 'client' => ['max_redirects' => 0, 'timeout' => 30]];
    }
}
