<?php

namespace App\Services\Ai;

use App\Models\Setting;
use App\Services\EncryptedSetting;

/**
 * The owner's AI choices. Off until turned on, and the key is kept encrypted.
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
        return (bool) ($this->all()['enabled'] ?? false) && $this->apiKey() !== null;
    }

    /**
     * @since 0.22.0
     */
    public function wanted(): bool
    {
        return (bool) ($this->all()['enabled'] ?? false);
    }

    /**
     * @since 0.22.0
     */
    public function model(): string
    {
        return (string) ($this->all()['model'] ?? '') ?: (string) config('docket.ai.model');
    }

    /**
     * @since 0.22.0
     */
    public function apiKey(): ?string
    {
        return $this->secrets->get(self::API_KEY);
    }

    /**
     * A blank key leaves the stored one.
     *
     * @since 0.22.0
     */
    public function save(bool $enabled, string $model, #[\SensitiveParameter] ?string $apiKey): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => ['enabled' => $enabled, 'model' => trim($model)]]);

        if (filled($apiKey)) {
            $this->secrets->set(self::API_KEY, $apiKey);
        }
    }

    /**
     * @since 0.22.0
     */
    public function removeKey(): void
    {
        $this->secrets->set(self::API_KEY, null);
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
