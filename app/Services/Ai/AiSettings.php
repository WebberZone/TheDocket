<?php

namespace App\Services\Ai;

use App\Models\Setting;

/**
 * The owner's AI choices. Nothing is sent unless the chosen provider is
 * connected: another one is never used in its place.
 *
 * @since 0.22.0
 */
class AiSettings
{
    private const KEY = 'ai';

    /**
     * @since 0.22.0
     */
    public function enabled(): bool
    {
        return $this->wanted() && $this->provider() !== null && $this->model() !== '';
    }

    /**
     * @since 0.22.0
     */
    public function wanted(): bool
    {
        return (bool) ($this->all()['enabled'] ?? true);
    }

    /**
     * The chosen provider, if it can be used.
     *
     * @since 0.22.0
     */
    public function provider(): ?Provider
    {
        $provider = app(Providers::class)->find((string) ($this->all()['provider'] ?? 'anthropic'));

        return $provider?->connected() ? $provider : null;
    }

    /**
     * The model for the given provider, or the chosen one.
     *
     * @since 0.22.0
     */
    public function model(?Provider $provider = null): string
    {
        $provider ??= $this->provider();

        return $provider === null ? '' : ((string) ($this->models()[$provider->id()] ?? '') ?: $provider->defaultModel());
    }

    /**
     * A blank model leaves the stored one.
     *
     * @since 0.22.0
     */
    public function choose(string $provider, ?string $model = null): void
    {
        $models = array_filter([...$this->models(), $provider => trim((string) $model) ?: ($this->models()[$provider] ?? '')]);
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['enabled' => $this->wanted(), 'provider' => $provider, 'models' => $models]]);
    }

    /**
     * A newly connected provider is chosen when none is in use.
     *
     * @since 0.23.0
     */
    public function connected(string $provider): void
    {
        if ($this->provider() === null) {
            $this->choose($provider);
        }
    }

    /**
     * @return array<string, string>
     */
    private function models(): array
    {
        $value = $this->all();

        return is_array($value['models'] ?? null) ? $value['models'] : array_filter(['anthropic' => (string) ($value['model'] ?? '')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function all(): array
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');

        return is_array($value) ? $value : [];
    }
}
