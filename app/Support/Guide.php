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
        'inbox' => 'reading',
        'archive' => 'reading',
        'favourites' => 'reading',
        'search' => 'saving-and-organising',
        'lists' => 'saving-and-organising',
        'tags' => 'saving-and-organising',
        'saved-views' => 'saving-and-organising',
        'reminders' => 'saving-and-organising',
        'broken-links' => 'saving-and-organising',
        'trash' => 'saving-and-organising',
        'feeds' => 'saving-and-organising',
        'media' => 'saving-and-organising',
        'capture' => 'browser-add-ons',
        'email' => 'email-capture',
        'import' => 'pocket-import',
        'tools' => 'backups-and-scheduler',
        'settings.reading' => 'reading',
        'settings.features' => 'saving-and-organising',
        'settings.fetching' => 'saving-and-organising',
        'settings.screenshots' => 'screenshot-previews',
        'settings.rules' => 'saving-and-organising',
        'settings.email-capture' => 'email-capture',
        'settings.kindle' => 'reading',
        'settings.ai' => 'security-and-privacy',
        'settings.sync' => 'obsidian',
        'settings.email' => 'email',
        'settings.backups' => 'backups-and-scheduler',
        'settings.security' => 'security-and-privacy',
        'settings.server' => 'installation',
    ];

    /**
     * @since 0.23.0
     */
    public static function url(string $slug): string
    {
        return self::BASE.$slug.'/';
    }
}
