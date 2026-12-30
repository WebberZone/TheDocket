<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * How dates are written on screen, in US order and the owner's time zone.
 * Times are stored in UTC.
 *
 * @since 0.23.0
 */
class DisplayDate
{
    /**
     * @since 0.28.0
     */
    public static function zone(): string
    {
        return (string) settings('timezone');
    }

    /**
     * The same moment on the owner's clock.
     *
     * @since 0.28.0
     */
    public static function local(?CarbonInterface $date = null): CarbonInterface
    {
        return ($date ?? now())->toImmutable()->setTimezone(self::zone());
    }

    /**
     * The owner's calendar day, comparable with a date-only column.
     *
     * @since 0.28.0
     */
    public static function today(): Carbon
    {
        return Carbon::parse(self::local()->toDateString());
    }

    /**
     * December 23, 2026.
     *
     * @since 0.23.0
     */
    public static function long(?CarbonInterface $date): ?string
    {
        return $date === null ? null : self::local($date)->format('F j, Y');
    }

    /**
     * Dec 23, 2026.
     *
     * @since 0.23.0
     */
    public static function short(?CarbonInterface $date): ?string
    {
        return $date === null ? null : self::local($date)->format('M j, Y');
    }

    /**
     * December 23, 2026 14:05.
     *
     * @since 0.23.0
     */
    public static function time(?CarbonInterface $date): ?string
    {
        return $date === null ? null : self::local($date)->format('F j, Y H:i');
    }

    /**
     * A calendar date with no time, such as a reminder or a publish date.
     *
     * @since 0.28.0
     */
    public static function day(?CarbonInterface $date): ?string
    {
        return $date?->format('F j, Y');
    }
}
