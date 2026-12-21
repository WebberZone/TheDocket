<?php

namespace App\Services\Import;

use App\Services\ImportResult;
use RuntimeException;

/**
 * Turns one service's export into the rows the importer reads.
 *
 * @since 0.22.0
 */
interface ImportConverter
{
    /**
     * @since 0.22.0
     *
     * @param  array<string, mixed>  $options
     *
     * @throws RuntimeException naming what is wrong with the file
     */
    public function convert(string $source, ImportRows $rows, ImportResult $result, array $options = []): void;
}
