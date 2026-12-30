<?php

namespace App\Support;

/**
 * The colors this browser shows the app in. Kept in a cookie so the page
 * arrives already themed; resources/js/theme.js sets it.
 *
 * @since 0.25.0
 */
class Theme
{
    public const COOKIE = 'docket_theme';

    public const CHOICES = ['system', 'light', 'sepia', 'dark'];

    /**
     * The chosen theme, "system" when none or an unknown one is set.
     *
     * @since 0.25.0
     */
    public static function current(): string
    {
        $theme = request()->cookie(self::COOKIE);

        return in_array($theme, self::CHOICES, true) ? $theme : 'system';
    }

    /**
     * The class for the <html> element.
     *
     * @since 0.25.0
     */
    public static function htmlClass(): string
    {
        return 'theme-'.self::current();
    }
}
