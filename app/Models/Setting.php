<?php

namespace App\Models;

use App\Services\Settings;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    /**
     * Keep the cached settings map current when its source rows change.
     *
     * @since 0.23.0
     */
    protected static function booted(): void
    {
        $forget = function (Setting $setting): void {
            Settings::forgetFor($setting->key);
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
