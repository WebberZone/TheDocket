<?php

namespace App\Services\Mail;

use App\Services\Connections\Field;

/**
 * Amazon SES through its API. A send-only key cannot be checked without
 * sending, so a test email confirms it.
 *
 * @since 0.23.0
 */
class AmazonSes extends BaseMailProvider
{
    public function id(): string
    {
        return 'ses';
    }

    public function name(): string
    {
        return 'Amazon SES';
    }

    public function description(): string
    {
        return 'Low-cost sending from your AWS account.';
    }

    public function beta(): bool
    {
        return true;
    }

    protected function ownFields(): array
    {
        return [
            new Field('region', 'Region', rules: ['max:32', 'regex:/^[a-z]{2}(-[a-z]+)+-\d$/'], help: 'For example, eu-west-1.'),
            Field::secret('key', 'Access key ID'),
            Field::secret('secret', 'Secret access key'),
        ];
    }

    public function transport(): array
    {
        return [
            'transport' => 'ses-v2',
            'region' => $this->value('region'),
            'key' => $this->value('key'),
            'secret' => $this->value('secret'),
            'token' => null,
            // The request is signed for one address: never follow elsewhere.
            'http' => ['allow_redirects' => false, 'timeout' => 30],
        ];
    }
}
