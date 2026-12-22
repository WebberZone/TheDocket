<?php

namespace App\Services\Pdf;

use RuntimeException;

/**
 * No text could be read. The message is shown to the owner.
 *
 * @since 0.22.0
 */
class PdfTextException extends RuntimeException
{
    /**
     * @param  bool  $unavailable  the server has no way to read it, so the file was never tried
     *
     * @since 0.22.0
     */
    public function __construct(string $message, public readonly bool $unavailable = false)
    {
        parent::__construct($message);
    }
}
