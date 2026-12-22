<?php

namespace App\Services\Ai;

use App\Models\Setting;
use App\Services\EncryptedSetting;

/**
 * The owner's AI choices. Nothing is sent without a key, which is kept encrypted.
 *
 * @since 0.22.0
 */
class AiSettings
{
    private const KEY = 'ai';

    private const API_KEY = 'ai.api_key';

    public function __construct(private readonly EncryptedSetting $secrets) {}

    /**
     * @since 0.22.0
     */
    public function enabled(): bool
    {
        return $this->wanted() && $this->apiKey() !== null && $this->model() !== '';
    }

    /**
     * @since 0.22.0
     */
    public function wanted(): bool
    {
        return (bool) ($this->all()['enabled'] ?? true);
    }

    /**
     * @since 0.22.0
     */
    public function provider(): Provider
    {
        return Provider::tryFrom((string) ($this->all()['provider'] ?? '')) ?? Provider::Anthropic;
    }

    /**
     * The model for the given provider, or the chosen one.
     *
     * @since 0.22.0
     */
    public function model(?Provider $provider = null): string
    {
        $provider ??= $this->provider();

        return (string) ($this->models()[$provider->value] ?? '') ?: $provider->defaultModel();
    }

    /**
     * The key for the given provider, or the chosen one. Each has its own.
     *
     * @since 0.22.0
     */
    public function apiKey(?Provider $provider = null): ?string
    {
        return $this->secrets->get($this->keyName($provider ?? $this->provider()));
    }

    /**
     * A blank key leaves the stored one, and a null switch leaves the switch.
     *
     * @since 0.22.0
     *
     * @param  array<string, string|null>  $models  by provider
     * @param  array<string, string|null>  $apiKeys  by provider
     */
    public function save(?bool $enabled, Provider $provider, array $models, #[\SensitiveParameter] array $apiKeys = []): void
    {
        $models = array_filter(array_map(fn (?string $model): string => trim((string) $model), [...$this->models(), ...$models]));
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['enabled' => $enabled ?? $this->wanted(), 'provider' => $provider->value, 'models' => $models]]);

        foreach (Provider::cases() as $case) {
            if (filled($apiKeys[$case->value] ?? null)) {
                $this->secrets->set($this->keyName($case), $apiKeys[$case->value]);
            }
        }
    }

    /**
     * @since 0.22.0
     */
    public function removeKey(Provider $provider): void
    {
        $this->secrets->set($this->keyName($provider), null);
    }

    // Anthropic keeps the name its key had when it was the only provider.
    private function keyName(Provider $provider): string
    {
        return $provider === Provider::Anthropic ? self::API_KEY : self::API_KEY.'.'.$provider->value;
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
