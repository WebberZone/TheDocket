<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A save refused because a usage limit is reached. The message is shown to
 * the reader as it is.
 *
 * @since 0.22.0
 */
class UsageLimitReached extends RuntimeException
{
    /**
     * @since 0.22.0
     *
     * @param  int  $status  HTTP status for the refusal.
     * @param  ?int  $retryAfter  Seconds until trying again can work, when known.
     */
    public function __construct(string $message, public readonly int $status = 403, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
