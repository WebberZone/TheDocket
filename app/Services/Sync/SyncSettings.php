<?php

namespace App\Services\Sync;

use App\Models\Setting;
use App\Services\EncryptedSetting;
use Illuminate\Support\Facades\DB;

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
     * Blank tokens leave the stored ones. A different Readwise account or
     * Notion parent page has none of the highlights, so they are sent again.
     *
     * @since 0.22.0
     *
     * @param  array{readwise: bool, notion: bool, notion_parent: ?string}  $choices
     * @param  array<string, ?string>  $tokens
     */
    public function save(array $choices, #[\SensitiveParameter] array $tokens): void
    {
        $old = $this->read(self::KEY);
        // Remembered past removal, to tell a new account from the same one.
        $account = $old['readwise_account'] ?? null;
        $parent = $old['last_notion_parent'] ?? null;

        if (filled($tokens['readwise'] ?? null)) {
            $new = hash_hmac('sha256', (string) $tokens['readwise'], (string) config('app.key'));

            if ($new !== $account) {
                DB::table('highlights')->update(['readwise_hash' => null]);
                $account = $new;
            }
        }

        if ($choices['notion_parent'] !== null && $choices['notion_parent'] !== $parent) {
            DB::table('highlights')->update(['notion_block_id' => null, 'notion_hash' => null]);
            DB::table('items')->update(['notion_page_id' => null]);
            $parent = $choices['notion_parent'];
        }

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $choices + ['readwise_account' => $account, 'last_notion_parent' => $parent]]);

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
