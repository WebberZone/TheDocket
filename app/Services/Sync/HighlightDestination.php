<?php

namespace App\Services\Sync;

use App\Services\Connections\Connection;

/**
 * Somewhere highlights can go.
 *
 * @since 0.23.0
 */
interface HighlightDestination extends Connection
{
    /**
     * False for one the server does not send to, such as notes kept on the
     * owner's computer: its card only explains how to set it up.
     */
    public function sends(): bool;

    /**
     * Send what is new or changed, until the deadline.
     *
     * @return array{0: int, 1: int} highlights sent and refused
     *
     * @throws SyncException
     */
    public function run(int $deadline): array;

    public function lastResult(): ?string;
}
