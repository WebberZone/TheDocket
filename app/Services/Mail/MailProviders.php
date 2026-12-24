<?php

namespace App\Services\Mail;

use App\Enums\SettingsSection;
use App\Services\Connections\Registry;

/**
 * The ways Docket can send email.
 *
 * @since 0.23.0
 *
 * @extends Registry<MailProvider>
 */
class MailProviders extends Registry
{
    public function section(): SettingsSection
    {
        return SettingsSection::Email;
    }

    protected function hook(): string
    {
        return 'docket.mail.providers';
    }

    protected function modules(): array
    {
        return [Smtp::class, ServerMail::class, AmazonSes::class, Brevo::class, CloudflareEmail::class, Mailgun::class, Postmark::class, Resend::class];
    }
}
