<?php

namespace App\Services\Epub;

use App\Models\Setting;

/**
 * The owner's Send to Kindle address. Only Amazon's addresses are accepted,
 * so it cannot be used to mail the library anywhere else.
 *
 * @since 0.22.0
 */
class Kindle
{
    public const KEY = 'kindle.email';

    public const PATTERN = '/^[^@\s]+@(?:kindle\.com|free\.kindle\.com)$/i';

    /**
     * Hosted libraries share the operator's mail, so it is off there unless
     * the library has "kindle.hosted" set.
     *
     * @since 0.22.0
     */
    public function available(): bool
    {
        return EpubBuilder::supported()
            && (! config('docket.hosted') || (bool) Setting::query()->where('key', 'kindle.hosted')->value('value'));
    }

    /**
     * @since 0.22.0
     */
    public function address(): ?string
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');

        return is_string($value) && preg_match(self::PATTERN, $value) === 1 ? $value : null;
    }

    /**
     * @since 0.22.0
     */
    public function save(?string $address): void
    {
        if ($address === null) {
            Setting::query()->where('key', self::KEY)->delete();

            return;
        }

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $address]);
    }
}
