<?php

namespace App\Services;

use App\Enums\Feature;
use App\Models\Setting;
use App\Services\Email\EmailInbox;
use App\Services\Epub\EpubBuilder;

/**
 * Which features are on for this library. An instance reads the cached
 * settings once, so ask one instance when checking several.
 *
 * @since 0.23.0
 */
class Features
{
    /** @var array<string, mixed>|null */
    private ?array $map = null;

    /**
     * Reads the switches from the settings.
     *
     * @since 0.23.0
     */
    public function __construct(private readonly Settings $settings) {}

    /**
     * On, and offered by this install.
     *
     * @since 0.23.0
     */
    public function enabled(Feature $feature): bool
    {
        $this->map ??= $this->settings->all();

        return (bool) ($this->map[$feature->key()] ?? false) && $this->available($feature);
    }

    /**
     * Whether this install can offer the feature at all. A hosted Docket
     * offers only what the operator lists in docket.hosted_features, read on
     * every call so an add-on can change it at runtime.
     *
     * @since 0.23.0
     */
    public function available(Feature $feature): bool
    {
        if (config('docket.hosted') && ! in_array($feature->value, (array) config('docket.hosted_features'), true)) {
            return false;
        }

        return match ($feature) {
            Feature::EmailCapture => app(EmailInbox::class)->available(),
            Feature::Epub => EpubBuilder::supported(),
            default => true,
        };
    }

    /**
     * Whether a feature is on until the owner says otherwise. Needs no
     * database, so the installer can ask before there is one.
     *
     * @since 0.23.0
     */
    public function onByDefault(Feature $feature): bool
    {
        return (bool) config('docket.'.$feature->key(), true);
    }

    /**
     * The offered features in the order of their names on screen.
     *
     * @since 0.23.0
     *
     * @return list<Feature>
     */
    public function offeredByLabel(): array
    {
        return collect($this->offered())->sortBy(fn (Feature $feature): string => __($feature->label()), SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /**
     * @since 0.23.0
     *
     * @return list<Feature>
     */
    public function offered(): array
    {
        return array_values(array_filter(Feature::cases(), $this->available(...)));
    }

    /**
     * Turn a feature on or off. Nothing it has stored is touched.
     *
     * @since 0.23.0
     */
    public function set(Feature $feature, bool $on): void
    {
        if ($row = $feature->row()) {
            $value = Setting::query()->where('key', $row)->value('value');
            Setting::query()->updateOrCreate(['key' => $row], ['value' => ['enabled' => $on] + (is_array($value) ? $value : [])]);
        } elseif (isset(Settings::fields()[$feature->key()])) {
            $this->settings->set($feature->key(), $on);
        } else {
            Setting::query()->updateOrCreate(['key' => $feature->key()], ['value' => $on]);
        }

        $this->map = null;
    }
}
