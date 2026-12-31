<?php

namespace App\Services;

use App\Enums\Feature;
use App\Enums\SettingsSection;
use App\Models\Setting;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\DB;

/**
 * DB-backed overrides for the tunable knobs in config/docket.php.
 *
 * The config file remains the source of truth for app-policy defaults and
 * the values that genuinely differ per host (env-derived). Anything listed
 * in self::FIELDS() can additionally be overridden at runtime through the
 * Settings page; the override lives in the `settings` table.
 *
 * `get()` returns the DB override if one exists, otherwise falls back to
 * `config("docket.$key")`. The merged map is cached forever and invalidated
 * when its source rows change, with memoized reads within each request or job.
 */
class Settings
{
    public const POLICY_FILTER = 'docket.settings.policy';

    public const CACHE_KEY = 'docket.settings.v4';

    public const MEMO = 'docket.settings.cache';

    /** Image settings a hosted Docket decides for itself. */
    private const HOSTED_FIXED = ['images.convert_to_webp', 'images.webp_quality', ...self::HOSTED_SCREENSHOTS, 'screenshots.cloudflare_api_token'];

    /**
     * The screenshot settings a hosted install takes from its config. The token
     * is read on its own, so it never enters the cached map.
     *
     * @since 0.25.1
     */
    private const HOSTED_SCREENSHOTS = ['screenshots.cloudflare_account_id', 'screenshots.interval'];

    /**
     * Whether this install shows and accepts a field.
     *
     * @since 0.23.0
     */
    public static function isOffered(string $key): bool
    {
        if (config('docket.hosted') && in_array($key, self::HOSTED_FIXED, true)) {
            return false;
        }

        return ! str_starts_with($key, 'feeds.') || app(Features::class)->available(Feature::Feeds);
    }

    /**
     * The editable fields, keyed by their dotted config path.
     *
     * Each entry:
     *  - section: the SettingsSection tab the field is shown on
     *  - label:  heading on the settings form
     *  - help:   explanatory line under the heading
     *  - type:   how the raw form input is cast before storage
     *      - string   -> trimmed string
     *      - int      -> integer
     *      - boolean  -> true/false
     *      - list_int -> array of positive integers (retry backoff seconds)
     *  - rules:  Laravel validation rules for the form input
     *  - feature: set for an on/off switch that only the Features tab shows
     *
     * @return array<string, array{section: SettingsSection, label: string, help: string, type: string, rules: list<mixed>, feature?: bool, guide?: string, guide_label?: string}>
     */
    public static function fields(): array
    {
        return [
            'words_per_minute' => [
                'section' => SettingsSection::Reading,
                'label' => 'Reading speed (words per minute)',
                'help' => 'Used to estimate reading time. Applies to articles fetched after the change.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:50', 'max:2000'],
            ],
            'timezone' => [
                'section' => SettingsSection::Reading,
                'label' => 'Time zone',
                'help' => 'Dates, reminders, the daily email and backups follow this zone.',
                'type' => 'timezone',
                'rules' => ['required', 'string', 'timezone'],
            ],
            'per_page' => [
                'section' => SettingsSection::Reading,
                'label' => 'Items per page',
                'help' => 'How many items the lists show before paginating.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:5', 'max:200'],
            ],
            'images.save' => [
                'section' => SettingsSection::Reading,
                'label' => 'Save pictures with articles',
                'help' => 'Turn off to save space. New articles are then saved without their pictures. Pictures already saved stay.',
                'type' => 'boolean',
                'rules' => ['required', 'boolean'],
            ],
            'fetch.timeout' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Fetch timeout (seconds)',
                'help' => 'How long to wait for a page to download before giving up.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:2', 'max:120'],
            ],
            'fetch.max_kb' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Largest page fetched (KB)',
                'help' => 'Downloads larger than this are abandoned and the item is marked as failed.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:64', 'max:51200'],
            ],
            'fetch.tries' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Fetch attempts',
                'help' => 'How many times the queued fetch job tries a page before recording a failure.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:1', 'max:10'],
            ],
            'fetch.backoff' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Fetch backoff (seconds)',
                'help' => 'Comma-separated seconds to wait between each attempt.',
                'type' => 'list_int',
                'rules' => ['required', 'string', 'max:255', 'regex:/^\s*\d+(\s*,\s*\d+)*\s*$/'],
            ],
            'images.max_per_item' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Images saved per article',
                'help' => 'Images downloaded (or tried) per article, lead image included, so articles survive link rot. Set to 0 to keep every image remote.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:0', 'max:500'],
            ],
            'images.convert_to_webp' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Convert saved images to WebP',
                'help' => 'Reduce image storage when this PHP server has GD with WebP support. Animated GIFs and unsupported images stay in their original format; failed or larger conversions also keep the original.',
                'type' => 'boolean',
                'rules' => ['required', 'boolean'],
            ],
            'images.webp_quality' => [
                'section' => SettingsSection::Fetching,
                'label' => 'WebP quality',
                'help' => 'Quality used when converting saved images. Lower values save more space but reduce image detail.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:40', 'max:95'],
            ],
            'page_copy.enabled' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Keep a copy of each original page',
                'help' => 'Save the whole original page of every newly fetched link, with its styles and images, so it can still be opened if the site changes or goes. Uses more storage.',
                'feature' => true,
                'type' => 'boolean',
                'rules' => ['required', 'boolean'],
            ],
            'page_copy.automatic' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Copy every new page',
                'help' => 'When page copies are on, copy each newly fetched page. Turn off to keep only the copies you ask for from an article’s More menu.',
                'type' => 'boolean',
                'rules' => ['required', 'boolean'],
            ],
            'link_check.enabled' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Check saved links',
                'help' => 'Ask each saved site now and then whether the page is still there, and list the links that stop answering.',
                'feature' => true,
                'type' => 'boolean',
                'rules' => ['required', 'boolean'],
            ],
            'feeds.max' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Feeds you can follow',
                'help' => 'Set to 0 for no limit.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:0', 'max:10000'],
            ],
            'feeds.items_per_day' => [
                'section' => SettingsSection::Fetching,
                'label' => 'New articles from feeds a day',
                'help' => 'All feeds together. Set to 0 for no limit.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:0', 'max:100000'],
            ],
            'feeds.max_items' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Articles from feeds kept',
                'help' => 'The Trash counts too. Nothing is deleted. Set to 0 for no limit.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:0', 'max:1000000'],
            ],
            'network.behind_cloudflare' => [
                'section' => SettingsSection::Server,
                'label' => __(':app is behind Cloudflare'),
                'help' => __('Turn on when visitors reach :app through Cloudflare’s proxy (the orange cloud in Cloudflare DNS). :app then sees each visitor’s real address, so sign-in limits apply per visitor, and recognizes HTTPS that ends at Cloudflare.'),
                'type' => 'boolean',
                'rules' => ['required', 'boolean'],
            ],
            'screenshots.enabled' => [
                'section' => SettingsSection::Screenshots,
                'label' => 'Capture browser screenshot previews',
                'help' => __('Optional. When configured, :app sends saved page URLs to Cloudflare Browser Run and stores the returned screenshot privately. Otherwise, featured images and the placeholder remain in use.'),
                'feature' => true,
                'type' => 'boolean',
                'rules' => ['required', 'boolean'],
            ],
            'screenshots.interval' => [
                'section' => SettingsSection::Screenshots,
                'label' => 'Seconds between screenshot captures',
                'help' => 'Cloudflare’s free plan takes one capture every 10 seconds. On a paid plan this can be 0.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:0', 'max:300'],
            ],
            'screenshots.cloudflare_account_id' => [
                'section' => SettingsSection::Screenshots,
                'label' => 'Cloudflare account ID',
                'help' => 'The account ID shown in your Cloudflare dashboard. Screenshot previews stay off until both this and an API token are configured.',
                'type' => 'string',
                'rules' => ['nullable', 'string', 'regex:/^[a-f0-9]{32}$/i'],
            ],
            'screenshots.cloudflare_api_token' => [
                'section' => SettingsSection::Screenshots,
                'label' => 'Cloudflare API token',
                'help' => 'Create a token with Browser Run – Edit permission. The token is encrypted with this installation’s APP_KEY and is never displayed again.',
                'type' => 'secret',
                'rules' => ['nullable', 'string', 'max:4096'],
            ],
            'assistants.write' => [
                'section' => SettingsSection::Assistants,
                'label' => 'Let assistants save and organize',
                'help' => 'Off: connected assistants can only search and read. On: every connected assistant can save links, organize them and move them to the Trash. A saved page could trick one into doing this, or into sending your notes away in a web address.',
                'type' => 'boolean',
                'rules' => ['required', 'boolean'],
            ],
            'offline.articles' => [
                'section' => SettingsSection::Reading,
                'label' => 'Articles kept for offline reading',
                'help' => 'Each browser or installed app you sign in on downloads this many of the newest Inbox articles, with their pictures, and refreshes them when opened online. This uses data, including on a mobile connection. Set to 0 to keep none.',
                'guide' => 'offline-reading',
                'guide_label' => 'How offline reading works',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:0', 'max:200'],
            ],
            'import.spacing_seconds' => [
                'section' => SettingsSection::Fetching,
                'label' => 'Import spacing (seconds)',
                'help' => 'Gap between extraction jobs queued by a Pocket import, so a large import fetches gently.',
                'type' => 'int',
                'rules' => ['required', 'integer', 'min:0', 'max:3600'],
            ],
        ];
    }

    /**
     * The editable fields shown on one settings tab, in display order.
     *
     * @return array<string, array{section: SettingsSection, label: string, help: string, type: string, rules: list<mixed>, feature?: bool, guide?: string, guide_label?: string}>
     */
    public static function fieldsFor(SettingsSection $section): array
    {
        return array_filter(self::fields(), static fn (array $field, string $key): bool => $field['section'] === $section && ! ($field['feature'] ?? false)
            && self::isOffered($key), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The tab a dotted settings key lives on.
     */
    public static function sectionFor(string $key): ?SettingsSection
    {
        return self::fields()[$key]['section'] ?? null;
    }

    /**
     * The HTML form field name for a settings key. PHP converts dots to
     * underscores in submitted form data, so a field named after the
     * dotted config path ("fetch.timeout") would arrive mangled and the
     * dotted validation rules would never see it. The form, rules and
     * controller all address the field by this underscore name instead.
     */
    public static function formKey(string $key): string
    {
        return str_replace('.', '_', $key);
    }

    /**
     * Read one setting: DB override if present, else the config default.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if ($key === 'screenshots.cloudflare_api_token') {
            if (config('docket.hosted')) {
                return config("docket.$key");
            }

            return app(EncryptedSetting::class)->get($key) ?? $default ?? config("docket.$key");
        }

        return $this->policy()[$key] ?? $this->resolved()[$key] ?? $default ?? config("docket.$key");
    }

    /**
     * The full merged map of editable settings (DB override over config).
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->policy() + $this->resolved();
    }

    /**
     * Hosted overrides applied outside the library cache.
     *
     * @since 0.27.1
     *
     * @return array<string, mixed>
     */
    private function policy(): array
    {
        return config('docket.hosted') ? app(Hooks::class)->filter(self::POLICY_FILTER, []) : [];
    }

    /** @return array<string, mixed> */
    private function resolved(): array
    {
        $stored = $this->stored();

        // Applied on every read: the operator decides, whatever a library stored.
        if (config('docket.hosted')) {
            $stored['images.convert_to_webp'] = true;
            $stored['images.webp_quality'] = config('docket.images.webp_quality');

            foreach (self::HOSTED_SCREENSHOTS as $key) {
                $stored[$key] = config("docket.$key");
            }
        }

        return $stored;
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        // A rolled-back write must not leave an uncommitted map in either cache.
        if (DB::transactionLevel() > 0) {
            return $this->load();
        }

        return app(self::MEMO)->rememberForever(self::CACHE_KEY, $this->load(...));
    }

    /**
     * @return array<string, mixed>
     */
    private function load(): array
    {
        $rows = Setting::query()->pluck('value', 'key')->all();
        $merged = [];

        foreach (self::fields() as $key => $field) {
            if ($field['type'] !== 'secret') {
                $merged[$key] = $rows[$key] ?? config("docket.$key");
            }
        }

        foreach (Feature::cases() as $feature) {
            $key = $feature->key();
            $row = $feature->row();
            $merged[$key] ??= $row === null
                ? (bool) ($rows[$key] ?? config("docket.$key", true))
                : (bool) ($rows[$row]['enabled'] ?? true);
        }

        return $merged;
    }

    public static function forgetFor(string $key): void
    {
        $type = self::fields()[$key]['type'] ?? null;

        if (($type !== null && $type !== 'secret')
            || in_array($key, array_map(static fn (Feature $feature): string => $feature->row() ?? $feature->key(), Feature::cases()), true)) {
            /** @var Repository $cache */
            $cache = app(self::MEMO);
            $cache->forget(self::CACHE_KEY);
        }
    }

    /**
     * Persist one override (cast to the field's type).
     */
    public function set(string $key, mixed $value): void
    {
        if ((self::fields()[$key]['type'] ?? null) === 'secret') {
            app(EncryptedSetting::class)->set($key, is_string($value) ? $value : null);

            return;
        }

        Setting::updateOrCreate(
            ['key' => $key],
            ['value' => $this->cast($key, $value)]
        );
    }

    /**
     * Format a stored value for a form input (arrays become comma strings).
     */
    public function forInput(string $key): string
    {
        if ($key === 'screenshots.cloudflare_api_token') {
            return '';
        }

        $value = $this->get($key);

        if (is_array($value)) {
            return implode(', ', $value);
        }

        return (string) $value;
    }

    /**
     * Cast a raw form input to the storage type declared in self::fields().
     */
    protected function cast(string $key, mixed $value): mixed
    {
        $type = self::fields()[$key]['type'] ?? 'string';

        return match ($type) {
            'int' => (int) $value,
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'list_int' => array_values(
                array_filter(
                    array_map(
                        static fn ($v) => (int) trim((string) $v),
                        explode(',', (string) $value)
                    ),
                    static fn ($v) => $v > 0
                )
            ),
            default => trim((string) $value),
        };
    }
}
