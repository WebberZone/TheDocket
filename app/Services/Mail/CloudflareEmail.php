<?php

namespace App\Services\Mail;

use App\Services\Connections\Field;

/**
 * Cloudflare Email Sending, through Laravel's own transport.
 *
 * @since 0.23.0
 */
class CloudflareEmail extends BaseMailProvider
{
    public function id(): string
    {
        return 'cloudflare';
    }

    public function name(): string
    {
        return 'Cloudflare';
    }

    public function description(): string
    {
        return 'Cloudflare Email Sending, for a domain on Cloudflare.';
    }

    public function beta(): bool
    {
        return true;
    }

    protected function ownFields(): array
    {
        return [
            new Field('account_id', 'Account ID', rules: ['regex:/^[a-f0-9]{32}$/']),
            Field::secret('key', 'API token'),
        ];
    }

    public function transport(): array
    {
        return ['account_id' => $this->value('account_id'), 'token' => $this->value('key'), 'client' => ['max_redirects' => 0, 'timeout' => 30]];
    }
}
