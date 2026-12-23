<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * How dates are written on screen, in US order.
 *
 * @since 0.23.0
 */
class DisplayDate
{
    /**
     * December 23, 2026.
     *
     * @since 0.23.0
     */
    public static function long(?CarbonInterface $date): ?string
    {
        return $date?->format('F j, Y');
    }

    /**
     * Dec 23, 2026.
     *
     * @since 0.23.0
     */
    public static function short(?CarbonInterface $date): ?string
    {
        return $date?->format('M j, Y');
    }

    /**
     * December 23, 2026 14:05.
     *
     * @since 0.23.0
     */
    public static function time(?CarbonInterface $date): ?string
    {
        return $date?->format('F j, Y H:i');
    }
}
