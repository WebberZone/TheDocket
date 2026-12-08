<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Where the Import page reads how a browser upload of a Pocket CSV is
 * getting on, now that the import runs in the background. One row in the
 * settings table: the state, the running counts, and when it last moved.
 */
class ImportStatus
{
    public const KEY = 'system.import.status';

    /**
     * A running import that has not reported for this long has died (its
     * worker was killed), so a new upload may start.
     */
    public const STALE_AFTER_MINUTES = 15;

    public function start(): void
    {
        $this->write('running', new ImportResult());
    }

    public function progress(ImportResult $result): void
    {
        $this->write('running', $result);
    }

    public function finish(ImportResult $result): void
    {
        $this->write('finished', $result);
    }

    public function fail(ImportResult $result, string $message): void
    {
        $this->write('failed', $result, $message);
    }

    /**
     * @return array{state: string, counts: array<string, int>, message: string|null, updated_at: string}|null
     */
    public function current(): ?array
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');

        return is_array($value) && isset($value['state'], $value['updated_at']) ? $value : null;
    }

    public function isRunning(): bool
    {
        $current = $this->current();

        return $current !== null
            && $current['state'] === 'running'
            && Carbon::parse($current['updated_at'])->gt(now()->subMinutes(self::STALE_AFTER_MINUTES));
    }

    protected function write(string $state, ImportResult $result, ?string $message = null): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => [
            'state' => $state,
            'counts' => $result->toArray(),
            'message' => $message,
            'updated_at' => now()->toIso8601String(),
        ]]);
    }
}
