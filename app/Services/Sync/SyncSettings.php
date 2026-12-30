<?php

namespace App\Services\Sync;

use App\Models\Setting;
use App\Support\DisplayDate;
use Illuminate\Support\Carbon;

/**
 * Which highlight destinations are connected, and how each last run went.
 *
 * @since 0.22.0
 */
class SyncSettings
{
    private const KEY = 'sync';

    private const STATUS = 'sync.status';

    /**
     * Whether the owner has connected this destination.
     *
     * @since 0.23.0
     */
    public function on(string $service): bool
    {
        return (bool) ($this->read(self::KEY)[$service] ?? false);
    }

    /**
     * @since 0.23.0
     */
    public function turn(string $service, bool $on): void
    {
        $this->put(self::KEY, [$service => $on] + $this->read(self::KEY));
    }

    /**
     * Remember an account or page, past disconnecting, and say whether it is
     * a different one.
     *
     * @since 0.23.0
     */
    public function changed(string $name, string $value): bool
    {
        $state = $this->read(self::KEY);

        if (($state[$name] ?? null) === $value) {
            return false;
        }

        $this->put(self::KEY, [$name => $value] + $state);

        return true;
    }

    /**
     * @since 0.22.0
     */
    public function record(string $service, string $message, bool $failed = false): void
    {
        $this->put(self::STATUS, [$service => ['message' => $message, 'at' => now()->toIso8601String(), 'failed' => $failed]] + $this->read(self::STATUS));
    }

    /**
     * @since 0.22.0
     */
    public function lastResult(string $service): ?string
    {
        $status = $this->read(self::STATUS)[$service] ?? null;

        return isset($status['at'], $status['message']) ? DisplayDate::time(Carbon::parse($status['at'])).': '.$status['message'] : null;
    }

    /**
     * @since 0.23.0
     */
    public function failed(string $service): bool
    {
        return (bool) ($this->read(self::STATUS)[$service]['failed'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function put(string $key, array $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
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
