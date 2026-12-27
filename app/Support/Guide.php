<?php

namespace App\Support;

/**
 * Which page of the documentation explains each screen.
 *
 * @since 0.23.0
 */
class Guide
{
    private const BASE = 'https://thedocket.uk/docs/';

    /**
     * Keyed by area, or "settings." and the tab. Every slug is a file in docs/.
     */
    public const PAGES = [
        'dashboard' => 'dashboard-and-status',
        'status' => 'dashboard-and-status',
        'inbox' => 'organizing',
        'archive' => 'organizing',
        'favourites' => 'organizing',
        'search' => 'organizing',
        'lists' => 'organizing',
        'tags' => 'organizing',
        'saved-views' => 'saved-views',
        'reminders' => 'reminders',
        'broken-links' => 'broken-links',
        'trash' => 'organizing',
        'storage' => 'storage',
        'feeds' => 'feeds',
        'media' => 'media-library',
        'capture' => 'saving-links',
        'email' => 'email-capture',
        'import' => 'import-and-export',
        'tools' => 'tools',
        'addons' => 'addons',
        'settings.reading' => 'reading',
        'settings.features' => 'features',
        'settings.fetching' => 'fetching',
        'settings.screenshots' => 'screenshot-previews',
        'settings.rules' => 'rules',
        'settings.email-capture' => 'email-capture',
        'settings.kindle' => 'kindle-and-epub',
        'settings.ai' => 'ai',
        'settings.sync' => 'highlights',
        'settings.assistants' => 'assistants',
        'settings.email' => 'email',
        'settings.backups' => 'backups-and-scheduler',
        'settings.security' => 'security-and-privacy',
        'settings.server' => 'server-settings',
    ];

    /**
     * @since 0.23.0
     */
    public static function url(string $slug): string
    {
        return self::BASE.$slug.'/';
    }
}
