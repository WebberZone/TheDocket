<?php

namespace App\Contracts;

use App\Support\Library;

/**
 * The hook for serving several libraries from one codebase. Bind an
 * implementation in a service provider's register() method; with none bound,
 * Docket uses .env as it always has.
 *
 * @since 0.22.0
 */
interface LibraryResolver
{
    /**
     * The library for this request or console command, asked once before any
     * provider boots. Null means the .env configuration, so throw (a 404,
     * say) rather than return null for a host that should not be served.
     *
     * @since 0.22.0
     */
    public function current(): ?Library;

    /**
     * The library a queued job belongs to, or null when it no longer exists.
     *
     * @since 0.22.0
     */
    public function find(string $key): ?Library;
}
