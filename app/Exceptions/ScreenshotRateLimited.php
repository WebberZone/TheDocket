<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The screenshot service is asking to be called later.
 *
 * @since 0.25.0
 */
class ScreenshotRateLimited extends RuntimeException
{
    /**
     * @since 0.25.0
     *
     * @param  int  $retryAfter  Seconds to wait before asking again.
     */
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('The screenshot service is busy.');
    }
}
