<?php

namespace App\Services\Ai\ChatGpt;

use Closure;

/**
 * Runs one piece of work at a time across processes. It must be held for
 * longer than a request can take.
 *
 * @since 0.23.0
 */
interface Lock
{
    public function run(Closure $work): mixed;
}
