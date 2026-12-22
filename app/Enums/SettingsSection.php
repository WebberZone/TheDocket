<?php

namespace App\Enums;

/**
 * The tabs of the Settings area. The backing value is the URL segment
 * (`/settings/{section}`), so an unknown segment is a 404 through
 * implicit enum route binding.
 */
enum SettingsSection: string
{
    case Reading = 'reading';
    case Fetching = 'fetching';
    case Screenshots = 'screenshots';
    case Ai = 'ai';
    case Sync = 'sync';
    case Email = 'email';
    case Backups = 'backups';
    case Security = 'security';
    case Server = 'server';

    /**
     * The tabs this install offers: hosted mode drops the ones that belong
     * to whoever runs the server.
     *
     * @since 0.22.0
     *
     * @return list<self>
     */
    public static function available(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $section): bool => $section->isAvailable()));
    }

    /**
     * Whether this tab is offered.
     *
     * @since 0.22.0
     */
    public function isAvailable(): bool
    {
        return ! config('docket.hosted') || ! in_array($this, [self::Email, self::Backups, self::Server], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Reading => 'Reading',
            self::Fetching => 'Fetching & images',
            self::Screenshots => 'Screenshots',
            self::Ai => 'AI',
            self::Sync => 'Sync',
            self::Email => 'Email',
            self::Backups => 'Backups',
            self::Security => 'Security',
            self::Server => 'Server',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Reading => 'How lists are paged, how reading time is estimated and what is kept for offline reading.',
            self::Fetching => 'How pages are downloaded, how many images are saved with them and how gently imports run.',
            self::Screenshots => 'Optional visual previews captured through Cloudflare Browser Run.',
            self::Ai => 'Optional summaries and tag suggestions from an AI service, with your own key.',
            self::Sync => 'Send highlights to Readwise, Notion or Obsidian.',
            self::Email => 'Outgoing email for password resets and backup failure alerts.',
            self::Backups => 'Verified off-site backups to an S3-compatible bucket.',
            self::Security => 'Two-factor authentication and API tokens.',
            self::Server => 'Proxy detection, background tasks and host details.',
        };
    }
}
