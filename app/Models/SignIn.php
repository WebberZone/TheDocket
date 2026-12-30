<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One sign-in to the account, or one refused attempt, kept for 30 days.
 *
 * @property int $id
 * @property string $method password, two-factor, passkey or remembered
 * @property bool $succeeded
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 *
 * @since 0.30.0
 */
class SignIn extends Model
{
    public const KEPT_DAYS = 30;

    public const UPDATED_AT = null;

    protected $fillable = ['method', 'succeeded', 'ip_address', 'user_agent'];

    /**
     * Keep one and drop the old ones. A failure here never blocks signing in.
     *
     * @since 0.30.0
     */
    public static function record(string $method, bool $succeeded = true): void
    {
        rescue(function () use ($method, $succeeded): void {
            self::prune();
            self::create(['method' => $method, 'succeeded' => $succeeded, 'ip_address' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 500)]);
        });
    }

    /**
     * Remove those past their time.
     *
     * @since 0.30.0
     */
    public static function prune(): void
    {
        self::where('created_at', '<', now()->subDays(self::KEPT_DAYS))->delete();
    }

    /**
     * @since 0.30.0
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['succeeded' => 'boolean'];
    }
}
