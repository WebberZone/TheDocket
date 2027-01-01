<?php

namespace App\Support;

use App\Services\Hooks;

/**
 * What this install calls itself and looks like. Each part has a filter, so
 * an add-on can put another brand on it. Read on every call: add-ons register
 * while the app boots. Images and stylesheets must be on this site, as the
 * content security policy blocks any other address.
 *
 * @since 0.23.0
 */
class Branding
{
    private const ICONS = [
        'icon' => '/icons/icon.svg',
        'icon_dark' => '/icons/icon-dark.svg',
        'touch' => '/icons/apple-touch-icon.png',
        'app' => '/icons/icon-512.png',
        'maskable' => '/icons/icon-maskable-512.png',
    ];

    /**
     * The product name, also put in place of :app in interface text.
     *
     * @since 0.23.0
     */
    public static function name(): string
    {
        return self::filter('name', (string) (config('docket.original_name') ?? config('app.name'))) ?: 'Docket';
    }

    /**
     * Give the framework the name too: its own emails read it from the config.
     * For once every add-on has booted. The first name is kept for name() to filter.
     *
     * @since 0.23.0
     */
    public static function apply(): void
    {
        $original = config('app.name');
        config(['docket.original_name' => $original]);
        config(['app.name' => self::name()]);

        if (config('mail.from.name') === $original) {
            config(['mail.from.name' => self::name()]);
        }
    }

    /**
     * The line after the name on the sign-in page, or null for none.
     *
     * @since 0.23.0
     */
    public static function tagline(): ?string
    {
        return self::filter('tagline', __('save now, read later'));
    }

    /**
     * The address of a square logo, or null for Docket's own.
     *
     * @since 0.23.0
     *
     * @param  string  $place  "menu" (dark background), "login" or "page" (light)
     */
    public static function logo(string $place): ?string
    {
        return self::filter('logo', null, $place);
    }

    /**
     * The address of a wide logo shown instead of the square one and the name, or null.
     *
     * @since 0.23.0
     *
     * @param  string  $place  "menu" (dark background) or "login" (light)
     */
    public static function wordmark(string $place): ?string
    {
        return self::filter('wordmark', null, $place);
    }

    /**
     * Browser and home screen icons. With a new "icon", any other left alone
     * uses it too, so the two brands are never mixed.
     *
     * @since 0.23.0
     *
     * @return array<string, string>
     */
    public static function icons(): array
    {
        $icons = array_intersect_key((array) self::filter('icons', self::ICONS), self::ICONS) + self::ICONS;

        if ($icons['icon'] !== self::ICONS['icon']) {
            foreach (self::ICONS as $key => $default) {
                $icons[$key] = $icons[$key] === $default ? $icons['icon'] : $icons[$key];
            }
        }

        return $icons;
    }

    /**
     * The color of the browser's own bars and of the installed app's window.
     *
     * @since 0.23.0
     */
    public static function themeColor(): string
    {
        return self::filter('theme_color', '#0f3d3e');
    }

    /**
     * Stylesheets loaded after Docket's own.
     *
     * @since 0.23.0
     *
     * @return list<string>
     */
    public static function stylesheets(): array
    {
        return array_values((array) self::filter('stylesheets', []));
    }

    /**
     * The address of a page of the documentation, or null to show no link.
     *
     * @since 0.23.0
     */
    public static function guideUrl(string $slug): ?string
    {
        return self::filter('guide_url', Guide::url($slug), $slug);
    }

    /**
     * The instructions an AI app follows to connect itself, or null for none.
     *
     * @since 0.24.0
     */
    public static function setupPromptUrl(): ?string
    {
        return self::filter('setup_prompt_url', route('assistants.prompt'));
    }

    /**
     * Where "Report a problem" leads, or null to show no link.
     *
     * @since 0.23.0
     */
    public static function supportUrl(): ?string
    {
        return self::filter('support_url', 'https://github.com/WebberZone/TheDocket/issues');
    }

    /**
     * Copyright line for sign-in and other guest views. Add-ons may return HTML.
     *
     * @since 0.32.0
     */
    public static function copyright(): string
    {
        $year = (int) date('Y');
        $default = '© '.$year.' '.e(self::name());

        return (string) self::filter('copyright', $default);
    }

    /**
     * The web app manifest, used when Docket is installed on a phone or desktop.
     *
     * @since 0.23.0
     *
     * @return array<string, mixed>
     */
    public static function manifest(): array
    {
        $icons = self::icons();

        return [
            'name' => self::name(),
            'short_name' => self::name(),
            'description' => __('Save links now, read them later.'),
            'id' => '/',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#f7f2e9',
            'theme_color' => self::themeColor(),
            'share_target' => [
                'action' => '/share',
                'method' => 'GET',
                'enctype' => 'application/x-www-form-urlencoded',
                'params' => ['title' => 'title', 'text' => 'text', 'url' => 'url'],
            ],
            'icons' => [
                ['src' => $icons['icon'], 'sizes' => 'any', 'purpose' => 'any'],
                ['src' => $icons['app'], 'sizes' => '512x512', 'purpose' => 'any'],
                ['src' => $icons['maskable'], 'sizes' => '512x512', 'purpose' => 'maskable'],
            ],
        ];
    }

    private static function filter(string $part, mixed $value, mixed ...$args): mixed
    {
        return app(Hooks::class)->filter('docket.brand.'.$part, $value, ...$args);
    }
}
