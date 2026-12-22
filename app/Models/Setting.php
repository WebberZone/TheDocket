<?php

namespace App\Models;

use App\Services\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    /**
     * Rows that hold feature switches are part of the cached settings map.
     *
     * @since 0.23.0
     */
    protected static function booted(): void
    {
        $forget = function (Setting $setting): void {
            if (in_array($setting->key, ['ai', 'email_capture'], true) || str_starts_with($setting->key, 'features.')) {
                Cache::forget(Settings::CACHE_KEY);
            }
        };

        static::saved($forget);
        static::deleted($forget);
    }

    protected function casts(): array
    {
        return [
            // 'array' (not 'json') so null/empty values don't choke the cast.
            'value' => 'array',
        ];
    }
}
