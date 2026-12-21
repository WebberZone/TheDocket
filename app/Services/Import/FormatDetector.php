<?php

namespace App\Services\Import;

use App\Enums\ImportFormat;
use App\Services\ImportResult;
use RuntimeException;

/**
 * Works out what an upload is from its contents, never its name, and turns
 * it into import rows.
 *
 * @since 0.22.0
 */
class FormatDetector
{
    private const HEAD_BYTES = 8192;

    /**
     * The converter an upload needs, or null when it is Pocket's CSV or ZIP.
     *
     * @since 0.22.0
     *
     * @throws RuntimeException when it is a kind of file Docket cannot import
     */
    public function detect(string $path): ?ImportFormat
    {
        $head = (string) @file_get_contents($path, false, null, 0, self::HEAD_BYTES);
        $start = ltrim($head, "\u{FEFF} \t\r\n");

        if ($start !== '' && ($start[0] === '{' || $start[0] === '[')) {
            if (preg_match('/"format"\s*:\s*"docket"/', $head) === 1) {
                return ImportFormat::DocketJson;
            }

            throw new RuntimeException('That JSON file is not an export Docket can read.');
        }

        return null;
    }

    /**
     * Write the rows for an upload to $target.
     *
     * @since 0.22.0
     *
     * @param  array<string, mixed>  $options
     *
     * @throws RuntimeException when the file cannot be read or holds no links
     */
    public function convert(ImportFormat $format, string $source, string $target, ImportResult $result, array $options = []): void
    {
        $rows = new ImportRows($target);

        try {
            $format->converter()->convert($source, $rows, $result, $options);
        } finally {
            $count = $rows->close();
        }

        if ($count === 0) {
            throw new RuntimeException('No links were found in that file.');
        }
    }
}
