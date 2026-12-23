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

    private const UNKNOWN_JSON = 'That JSON file is not an export :app can read.';

    /** Headers Pocket's export, and Docket's CSV in its shape, can have. */
    private const POCKET_HEADERS = ['url', 'title', 'tags', 'status', 'time_added', 'cursor'];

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

        if ($start !== '' && $start[0] === '{') {
            if (preg_match('/"format"\s*:\s*"docket"/', $head) === 1) {
                return ImportFormat::DocketJson;
            }

            return $this->jsonObject($path);
        }

        if ($start !== '' && $start[0] === '[') {
            return $this->jsonArray($path);
        }

        if (str_starts_with($head, "PK\x03\x04")) {
            return OmnivoreConverter::recognisesZip($path) ? ImportFormat::Omnivore : null;
        }

        if ($start !== '' && $start[0] === '<') {
            if (BookmarksConverter::recognises($head)) {
                return ImportFormat::Bookmarks;
            }

            throw new RuntimeException('That HTML file is not a bookmarks export.');
        }

        return $this->isPocketCsv($head) ? null : ImportFormat::Csv;
    }

    /**
     * Karakeep and Linkwarden both export an object, told apart by what it
     * holds rather than by where its keys come.
     */
    private function jsonObject(string $path): ImportFormat
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        try {
            if (app(KarakeepConverter::class)->recognises($handle)) {
                return ImportFormat::Karakeep;
            }

            rewind($handle);

            if (app(LinkwardenConverter::class)->recognises($handle)) {
                return ImportFormat::Linkwarden;
            }
        } finally {
            fclose($handle);
        }

        throw new RuntimeException(__(self::UNKNOWN_JSON));
    }

    /**
     * wallabag and Omnivore both export a list, told apart by its fields.
     */
    private function jsonArray(string $path): ImportFormat
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        try {
            foreach (app(JsonArrayReader::class)->objects($handle) as $first) {
                if (array_key_exists('is_archived', $first) || array_key_exists('is_starred', $first)) {
                    return ImportFormat::Wallabag;
                }

                if (isset($first['url']) && (isset($first['savedAt']) || isset($first['labels']) || isset($first['slug']))) {
                    return ImportFormat::Omnivore;
                }

                break;
            }
        } finally {
            fclose($handle);
        }

        throw new RuntimeException(__(self::UNKNOWN_JSON));
    }

    /**
     * Pocket's shape is read as it is; any other CSV needs its columns chosen.
     */
    private function isPocketCsv(string $head): bool
    {
        $line = strtok(str_replace("\u{FEFF}", '', $head), "\r\n");
        $names = array_map(fn (?string $name): string => strtolower(trim((string) $name)), str_getcsv((string) $line, ',', '"', ''));

        return in_array('url', $names, true)
            && (in_array('time_added', $names, true) || array_diff($names, self::POCKET_HEADERS) === []);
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
            $format->converter()?->convert($source, $rows, $result, $options);
        } finally {
            $count = $rows->close();
        }

        if ($count === 0) {
            throw new RuntimeException('No links were found in that file.');
        }
    }
}
