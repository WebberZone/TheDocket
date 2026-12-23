<?php

namespace App\Services\Mail;

use App\Services\Connections\Connection;

/**
 * One way to send email. One is in use at a time.
 *
 * @since 0.23.0
 */
interface MailProvider extends Connection
{
    /**
     * The mailer name this provider configures.
     */
    public function mailer(): string;

    /**
     * Laravel mailer settings from the stored values, or null when it cannot
     * send from here.
     *
     * @return array<string, mixed>|null
     */
    public function transport(): ?array;

    /**
     * SMTP services whose host, port and encryption can be filled in.
     *
     * @return array<string, string> name by ID
     */
    public function presets(): array;

    /**
     * Field values to fill the form with instead of the stored ones.
     *
     * @return array<string, string>
     */
    public function prefill(?string $preset): array;

    /**
     * One line on what to sign in with for the chosen preset.
     *
     * @since 0.23.0
     */
    public function note(?string $preset): ?string;
}
