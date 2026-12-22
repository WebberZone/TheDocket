<?php

namespace App\Services\Sync;

use App\Models\Setting;
use App\Services\EncryptedSetting;

/**
 * Where highlights are sent. Everything is off until the owner turns it on.
 *
 * @since 0.22.0
 */
class SyncSettings
{
    public const SERVICES = ['readwise' => 'Readwise', 'notion' => 'Notion'];

    private const KEY = 'sync';

    private const STATUS = 'sync.status';

    public function __construct(private readonly EncryptedSetting $secrets) {}

    /**
     * @since 0.22.0
     */
    public function wanted(string $service): bool
    {
        return (bool) ($this->read(self::KEY)[$service] ?? false);
    }

    /**
     * Turned on and given what it needs.
     *
     * @since 0.22.0
     */
    public function enabled(string $service): bool
    {
        return $this->wanted($service) && $this->token($service) !== null && ($service !== 'notion' || $this->notionParent() !== null);
    }

    /**
     * @since 0.22.0
     */
    public function obsidian(): bool
    {
        return (bool) ($this->read(self::KEY)['obsidian'] ?? false);
    }

    /**
     * @since 0.22.0
     */
    public function notionParent(): ?string
    {
        return ($this->read(self::KEY)['notion_parent'] ?? '') ?: null;
    }

    /**
     * @since 0.22.0
     */
    public function token(string $service): ?string
    {
        return $this->secrets->get(self::KEY.'.'.$service.'_token');
    }

    /**
     * Blank tokens leave the stored ones.
     *
     * @since 0.22.0
     *
     * @param  array{readwise: bool, notion: bool, obsidian: bool, notion_parent: ?string}  $choices
     * @param  array<string, ?string>  $tokens
     */
    public function save(array $choices, #[\SensitiveParameter] array $tokens): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $choices]);

        foreach (array_filter($tokens, 'filled') as $service => $token) {
            $this->secrets->set(self::KEY.'.'.$service.'_token', $token);
        }
    }

    /**
     * Delete a stored token, which turns that service off.
     *
     * @since 0.22.0
     */
    public function forget(string $service): void
    {
        $this->secrets->set(self::KEY.'.'.$service.'_token', null);
    }

    /**
     * @since 0.22.0
     */
    public function record(string $service, string $message): void
    {
        Setting::query()->updateOrCreate(['key' => self::STATUS], ['value' => [$service => now()->format('j F Y H:i').': '.$message] + $this->read(self::STATUS)]);
    }

    /**
     * @since 0.22.0
     */
    public function lastResult(string $service): ?string
    {
        return $this->read(self::STATUS)[$service] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $key): array
    {
        $value = Setting::query()->where('key', $key)->value('value');

        return is_array($value) ? $value : [];
    }
}
