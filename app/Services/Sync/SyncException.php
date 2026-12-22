<?php

namespace App\Services\Sync;

use RuntimeException;

/**
 * A highlight sync stopped. The message is shown to the owner.
 *
 * @since 0.22.0
 */
class SyncException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }

    /**
     * The service refused this content or has lost this page; others may
     * still go through.
     *
     * @since 0.22.0
     */
    public function concernsOneArticle(): bool
    {
        return in_array($this->status, [400, 404], true);
    }
}
