<?php

namespace App\Services\Fetching;

use Closure;
use GuzzleHttp\Psr7\Stream;
use OverflowException;
use RuntimeException;

/**
 * The sink SafeHttpClient writes response bodies into.
 *
 * cURL hands this stream the body already decompressed (content decoding
 * happens before the write callback), so counting here bounds the bytes
 * that end up in memory — a gzip bomb is stopped while it inflates, not
 * after. The wire bytes are separately capped by the progress callback,
 * which sees the compressed size. The overflow callback runs before the
 * transfer is aborted so the caller knows a size cap tripped rather than
 * a connection failure.
 */
class CappedBodyStream extends Stream
{
    public function __construct(
        protected int $maxBytes,
        protected Closure $onOverflow,
    ) {
        $stream = fopen('php://temp', 'w+');

        if ($stream === false) {
            throw new RuntimeException('Could not open a temporary stream for the response body.');
        }

        parent::__construct($stream);
    }

    public function write(string $string): int
    {
        if ($this->tell() + strlen($string) > $this->maxBytes) {
            ($this->onOverflow)();

            throw new OverflowException('The response body is larger than the allowed limit.');
        }

        return parent::write($string);
    }
}
