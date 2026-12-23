<?php

namespace App\Services\Connections;

/**
 * What a connection card says about its service.
 *
 * @since 0.23.0
 */
enum ConnectionStatus
{
    case NotConnected;
    case Connected;
    case NeedsAttention;

    public function label(): string
    {
        return match ($this) {
            self::NotConnected => 'Not connected',
            self::Connected => 'Connected',
            self::NeedsAttention => 'Needs attention',
        };
    }

    /**
     * Literal classes, so Tailwind keeps them.
     *
     * @since 0.23.0
     */
    public function classes(): string
    {
        return match ($this) {
            self::NotConnected => 'bg-slate-100 text-slate-700',
            self::Connected => 'bg-teal-50 text-teal-800',
            self::NeedsAttention => 'bg-amber-100 text-amber-900',
        };
    }
}
