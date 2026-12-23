<?php

namespace App\Services\Import;

use App\Services\ImportResult;
use RuntimeException;

/**
 * Turns Docket's JSON into what Restorer reads: one item to a line, and the
 * other sections in a small file beside them. The whole document is read here,
 * so a damaged one is refused before anything is saved.
 *
 * @since 0.22.0
 */
class DocketJsonConverter
{
    public const ITEMS = 'items.jsonl';

    public const EXTRAS = 'extras.json';

    public const SECTIONS = ['lists', 'tags', 'views', 'feeds', 'preferences', 'rules'];

    private const WRITE_FAILED = ':app could not prepare the upload: the server may be out of disk space.';

    public function __construct(private readonly JsonArrayReader $reader) {}

    /**
     * @since 0.23.0
     *
     * @param  string  $source  links.json, or one JSON file holding everything
     * @param  string|null  $settings  settings.json, when it is a file of its own
     *
     * @throws RuntimeException when a file is damaged or holds nothing
     */
    public function prepare(string $source, ?string $settings, string $folder, ImportResult $result): void
    {
        $handle = @fopen($source, 'rb');
        $sections = @fopen($settings ?? $source, 'rb');

        if ($handle === false || $sections === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        if (! is_dir($folder)) {
            @mkdir($folder, 0755, true);
        }

        $partial = $folder.'/'.self::ITEMS.'.part';
        $rows = @fopen($partial, 'wb');

        try {
            if ($rows === false) {
                throw new RuntimeException(__(self::WRITE_FAILED));
            }

            $count = 0;
            $oversized = 0;
            // Left out and counted, so one huge entry does not block the rest.
            $skip = function () use (&$oversized): void {
                $oversized++;
            };

            foreach ($this->reader->section($handle, 'items', $skip) as $item) {
                $line = json_encode($item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";

                if (@fwrite($rows, $line) !== strlen($line)) {
                    throw new RuntimeException(__(self::WRITE_FAILED));
                }

                $count++;
            }

            $extras = [];

            foreach (self::SECTIONS as $section) {
                rewind($sections);
                $extras[$section] = iterator_to_array($this->reader->section($sections, $section, $skip), false);
                $count += count($extras[$section]);
            }

            if ($count + $oversized === 0) {
                throw new RuntimeException('No links were found in that file.');
            }

            $json = (string) json_encode($extras, JSON_INVALID_UTF8_SUBSTITUTE);

            if (@file_put_contents($folder.'/'.self::EXTRAS, $json) !== strlen($json) || ! fclose($rows) || ! rename($partial, $folder.'/'.self::ITEMS)) {
                throw new RuntimeException(__(self::WRITE_FAILED));
            }

            $result->oversized += $oversized;
        } finally {
            fclose($handle);
            fclose($sections);

            if (is_resource($rows)) {
                fclose($rows);
            }

            @unlink($partial);
        }
    }
}
