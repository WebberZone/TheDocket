<?php

namespace App\Services\Export;

use App\Enums\Feature;
use App\Models\Setting;
use App\Models\Tag;
use App\Services\DailyEmail;
use App\Services\Digest;
use App\Services\Features;
use App\Services\Settings;
use Illuminate\Support\Facades\Validator;

/**
 * The preferences an export carries. Only what is named here leaves or comes
 * back: no key, connection, mail, backup or server setting, and no address that
 * books or mail are sent to, which takes the password to change.
 *
 * @since 0.23.0
 */
class Preferences
{
    private const FIELDS = [
        'words_per_minute', 'timezone', 'per_page', 'fetch.timeout', 'fetch.max_kb', 'fetch.tries', 'fetch.backoff', 'page_copy.automatic',
        'images.save', 'images.max_per_item', 'images.convert_to_webp', 'images.webp_quality', 'offline.articles',
        'import.spacing_seconds', 'feeds.max', 'feeds.items_per_day', 'feeds.max_items',
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * Only what the owner has set, never a default.
     *
     * @since 0.23.0
     *
     * @return list<array{key: string, value: mixed}>
     */
    public function export(): array
    {
        $rows = Setting::query()->get()->pluck('value', 'key');
        $preferences = [];

        foreach (self::FIELDS as $key) {
            if ($rows->has($key)) {
                $preferences[] = ['key' => $key, 'value' => $rows[$key]];
            }
        }

        foreach (Feature::cases() as $feature) {
            $value = $feature->row() ? ($rows[$feature->row()]['enabled'] ?? null) : $rows->get($feature->key());

            if ($value !== null) {
                $preferences[] = ['key' => 'feature:'.$feature->value, 'value' => (bool) $value];
            }
        }

        $digest = $rows->get('digest');

        if (is_array($digest)) {
            $preferences[] = ['key' => 'digest', 'value' => [
                'mode' => $digest['mode'] ?? 'off',
                'tag' => isset($digest['tag_id']) ? Tag::query()->whereKey($digest['tag_id'])->value('name') : null,
                'email' => (bool) ($digest['email'] ?? false),
            ]];
        }

        $email = $rows->get('daily_email');

        if (is_array($email)) {
            $preferences[] = ['key' => 'daily_email', 'value' => [
                'hour' => $email['hour'] ?? DailyEmail::DEFAULT_HOUR,
                'reminders' => (bool) ($email['reminders'] ?? false),
            ]];
        }

        return $preferences;
    }

    /**
     * Apply one, from an untrusted file, unless this library has its own.
     *
     * @since 0.23.0
     */
    public function restore(string $key, mixed $value): void
    {
        if (str_starts_with($key, 'feature:')) {
            $this->restoreFeature(Feature::tryFrom(substr($key, 8)), $value);
        } elseif (Setting::query()->where('key', $key)->exists()) {
            return;
        } elseif (in_array($key, self::FIELDS, true)) {
            $this->restoreField($key, $value);
        } elseif ($key === 'digest') {
            $this->restoreDigest($value);
        } elseif ($key === 'daily_email') {
            $this->restoreDailyEmail($value);
        }
    }

    private function restoreDailyEmail(mixed $value): void
    {
        $features = app(Features::class);
        $reminders = $features->available(Feature::Reminders);

        if (! is_array($value) || (! $reminders && ! $features->available(Feature::Digest))) {
            return;
        }

        $hour = $value['hour'] ?? null;

        app(DailyEmail::class)->save(
            is_int($hour) && $hour >= 0 && $hour <= 23 ? $hour : null,
            $reminders && ($value['reminders'] ?? false) === true,
        );
    }

    private function restoreFeature(?Feature $feature, mixed $value): void
    {
        if ($feature === null || ! is_bool($value) || ! app(Features::class)->available($feature)) {
            return;
        }

        $stored = Setting::query()->where('key', $feature->row() ?? $feature->key())->first();

        if ($stored === null || ($feature->row() !== null && ! isset($stored->value['enabled']))) {
            app(Features::class)->set($feature, $value);
        }
    }

    private function restoreField(string $key, mixed $value): void
    {
        if (Settings::sectionFor($key)?->isAvailable() !== true || ! Settings::isOffered($key)) {
            return;
        }

        $input = is_array($value) ? implode(', ', array_filter($value, 'is_scalar')) : $value;

        if (Validator::make(['value' => $input], ['value' => Settings::fields()[$key]['rules']])->passes()) {
            $this->settings->set($key, $input);
        }
    }

    private function restoreDigest(mixed $value): void
    {
        if (! app(Features::class)->available(Feature::Digest)
            || ! is_array($value) || ! in_array($value['mode'] ?? null, Digest::MODES, true)) {
            return;
        }

        $tag = is_string($value['tag'] ?? null) ? (Tag::idsForNames([$value['tag']])[0] ?? null) : null;

        if ($value['mode'] !== 'tag' || $tag !== null) {
            app(Digest::class)->save($value['mode'], $tag, ($value['email'] ?? false) === true);
        }
    }
}
