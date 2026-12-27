<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The screenshot service refused a capture for now: too many requests, or the
 * plan's time for the day is used up.
 *
 * @since 0.25.1
 */
class ScreenshotRateLimited extends RuntimeException
{
    /**
     * @since 0.25.1
     *
     * @param  ?int  $retryAfter  Seconds the service asked to wait, when it said.
     */
    public function __construct(public readonly ?int $retryAfter = null)
    {
        parent::__construct('The screenshot service is refusing captures for now.');
    }
}
