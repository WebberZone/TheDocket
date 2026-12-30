<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class EncryptedSetting
{
    public function get(string $key): ?string
    {
        $stored = Setting::query()->where('key', $key)->value('value');
        $data = is_array($stored) ? $stored : json_decode((string) $stored, true);

        if (! is_array($data) || ! is_string($data['encrypted'] ?? null)) {
            return null;
        }

        try {
            return Crypt::decryptString($data['encrypted']);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * A value was saved but the current APP_KEY cannot read it.
     *
     * @since 0.28.0
     */
    public function unreadable(string $key): bool
    {
        return Setting::query()->where('key', $key)->exists() && $this->get($key) === null;
    }

    public function set(string $key, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            Setting::query()->where('key', $key)->delete();

            return;
        }

        Setting::updateOrCreate(
            ['key' => $key],
            ['value' => ['encrypted' => Crypt::encryptString(trim($value))]]
        );
    }
}
