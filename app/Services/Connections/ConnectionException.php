<?php

namespace App\Services\Connections;

use RuntimeException;

/**
 * A service refused a connection. The message is shown to the owner.
 *
 * @since 0.23.0
 */
class ConnectionException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
