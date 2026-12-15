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
    case Email = 'email';
    case Backups = 'backups';
    case Security = 'security';
    case Server = 'server';

    public function label(): string
    {
        return match ($this) {
            self::Reading => 'Reading',
            self::Fetching => 'Fetching & images',
            self::Screenshots => 'Screenshots',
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
            self::Email => 'Outgoing email for password resets and backup failure alerts.',
            self::Backups => 'Verified off-site backups to an S3-compatible bucket.',
            self::Security => 'Two-factor authentication and API tokens.',
            self::Server => 'Proxy detection, background tasks and host details.',
        };
    }
}
