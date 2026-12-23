<?php

namespace App\Services\Mail;

use App\Services\MailSettings;

/**
 * The mail program installed on the server.
 *
 * @since 0.23.0
 */
class ServerMail extends BaseMailProvider
{
    public function id(): string
    {
        return 'sendmail';
    }

    public function name(): string
    {
        return 'Server mail';
    }

    public function description(): string
    {
        return 'Your server\'s own mail program. No setup, but it may land in spam.';
    }

    public function available(): bool
    {
        return app(MailSettings::class)->sendmailBinary() !== null;
    }

    public function transport(): ?array
    {
        $binary = app(MailSettings::class)->sendmailBinary();

        return $binary === null ? null : ['path' => $binary.' -bs -i'];
    }
}
