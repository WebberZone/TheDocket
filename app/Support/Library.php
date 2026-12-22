<?php

namespace App\Support;

/**
 * Where one library's data lives, for a codebase that serves several
 * separate libraries. A self-hosted install has no Library: it uses .env.
 *
 * @since 0.22.0
 */
final class Library
{
    /**
     * @since 0.22.0
     *
     * @param  string  $key  Stable identifier; queued jobs carry it.
     * @param  string  $database  Path of the SQLite database file.
     * @param  string  $storage  Directory for this library's files: media and uploads
     *                           go in "private", installer state in "install".
     * @param  array<string, mixed>  $config  Further config overrides, by dotted key, such as
     *                                        "app.url", or "docket.media.disk" with a disk for an S3 prefix.
     * @param  ?UsageLimits  $limits  This library's usage limits; null falls back to the
     *                                container binding of UsageLimits.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $database,
        public readonly string $storage,
        public readonly array $config = [],
        public readonly ?UsageLimits $limits = null,
    ) {}
}
