<?php

namespace App\Services\Import;

use App\Services\ImportResult;
use RuntimeException;

/**
 * Any CSV, read through the columns the owner chose. Covers exports from
 * Instapaper, Raindrop, Readwise Reader and others.
 *
 * @since 0.22.0
 */
class CsvConverter implements ImportConverter
{
    /** What a column can be used for => the header names guessed for it. */
    public const FIELDS = [
        'url' => ['url', 'link', 'uri', 'href', 'address'],
        'title' => ['title', 'name'],
        'tags' => ['tags', 'document tags', 'labels', 'tag'],
        'folder' => ['folder', 'collection', 'list', 'location'],
        'date' => ['time_added', 'timestamp', 'created', 'created_at', 'saved date', 'saved_at', 'date added', 'added', 'date'],
        'status' => ['status', 'archived', 'is_archived', 'read', 'state'],
        'favourite' => ['favourite', 'favorite', 'starred', 'is_starred', 'liked'],
        // Not "description", which is often the publisher's.
        'note' => ['note', 'notes'],
    ];

    private const MAX_HEADER_BYTES = 8192;

    private const YES = ['1', 'true', 'yes'];

    /**
     * The header row, the delimiter it uses, the first few rows and the
     * guessed columns. A file whose first row holds a link has no header:
     * its names are blank and that row is data.
     *
     * @since 0.22.0
     *
     * @return array{header: list<string>, delimiter: string, sample: list<list<string>>, guess: array<string, int>}
     *
     * @throws RuntimeException when there is no usable header
     */
    public function preview(string $path, int $samples = 3): array
    {
        $handle = $this->open($path);

        try {
            [$header, $delimiter, $guess] = $this->header($handle);
            $sample = [];

            while (count($sample) < $samples && ($row = $this->row($handle, $delimiter)) !== null) {
                $sample[] = array_map(fn (string $value): string => mb_substr($value, 0, 120), $row);
            }

            return ['header' => $header, 'delimiter' => $delimiter, 'sample' => $sample, 'guess' => $guess];
        } finally {
            fclose($handle);
        }
    }

    /**
     * The column positions guessed from the header names.
     *
     * @since 0.22.0
     *
     * @param  list<string>  $header
     * @return array<string, int>
     */
    public static function guess(array $header): array
    {
        $names = array_map(fn (string $name): string => mb_strtolower(trim($name)), $header);
        $columns = [];

        foreach (self::FIELDS as $field => $candidates) {
            foreach ($candidates as $candidate) {
                $position = array_search($candidate, $names, true);

                if ($position !== false) {
                    $columns[$field] = $position;

                    break;
                }
            }
        }

        return $columns;
    }

    /**
     * @since 0.22.0
     */
    public function convert(string $source, ImportRows $rows, ImportResult $result, array $options = []): void
    {
        $handle = $this->open($source);

        try {
            [$header, $delimiter, $guess] = $this->header($handle);
            $columns = (array) ($options['columns'] ?? $guess);
            $reader = count(array_intersect(array_map('mb_strtolower', $header), ['document tags', 'location'])) === 2;

            if (! isset($columns['url'])) {
                throw new RuntimeException('Choose which column holds the link.');
            }

            while (($row = $this->row($handle, $delimiter)) !== null) {
                $value = fn (string $field): string => isset($columns[$field]) ? trim($row[(int) $columns[$field]] ?? '') : '';

                $folder = $value('folder');
                $place = mb_strtolower($folder);

                // Instapaper and Readwise keep read and starred state as folder names.
                $states = ['', 'unread', 'inbox', 'unsorted', 'archive', 'archived', 'starred', ...($reader ? ['new', 'later'] : [])];
                $lists = in_array($place, $states, true) ? [] : [$reader ? mb_ucfirst($folder) : $folder];

                $rows->add([
                    'url' => $value('url'),
                    'title' => $value('title'),
                    'note' => $value('note'),
                    'added_at' => $value('date'),
                    'tags' => $this->tags($value('tags')),
                    'lists' => $lists,
                    'archived' => in_array($place, ['archive', 'archived'], true)
                        || in_array(mb_strtolower($value('status')), [...self::YES, 'archive', 'archived', 'read'], true),
                    'favourite' => $place === 'starred'
                        || in_array(mb_strtolower($value('favourite')), [...self::YES, 'starred', 'favourite', 'favorite'], true),
                ]);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Comma or pipe separated, or a bracketed list as some exports write it:
     * JSON, or Python's form with either kind of quote (Readwise Reader).
     *
     * @return list<string>
     */
    private function tags(string $value): array
    {
        if (str_starts_with($value, '[')) {
            $decoded = json_decode($value, true);

            if (is_array($decoded)) {
                return array_values(array_filter($decoded, 'is_string'));
            }

            $quoted = '\'((?:\\\\.|[^\'\\\\])*)\'|"((?:\\\\.|[^"\\\\])*)"';

            if (preg_match('/^\[\s*(?:(?:'.$quoted.')\s*(?:,\s*|(?=\])))+\]$/s', $value) === 1) {
                preg_match_all('/'.$quoted.'/s', $value, $matches, PREG_SET_ORDER);

                return array_values(array_filter(array_map(fn (array $match): string => trim(stripslashes($match[2] ?? $match[1])), $matches)));
            }

            $value = trim($value, '[]');
        }

        $tags = preg_split('/[,|]/', $value) ?: [];

        return array_values(array_filter(array_map(fn (string $tag): string => trim($tag, " \t'\""), $tags)));
    }

    /**
     * @return resource
     */
    private function open(string $path)
    {
        $handle = is_readable($path) ? fopen($path, 'rb') : false;

        if ($handle === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        return $handle;
    }

    /**
     * Read the header, leaving the handle at the first row of data.
     *
     * @param  resource  $handle
     * @return array{0: list<string>, 1: string, 2: array<string, int>}
     */
    private function header($handle): array
    {
        $line = (string) fgets($handle, self::MAX_HEADER_BYTES + 1);

        if (strlen($line) >= self::MAX_HEADER_BYTES && ! str_ends_with($line, "\n")) {
            throw new RuntimeException('That file\'s first line is too long to be a CSV header.');
        }

        $line = rtrim(str_replace("\u{FEFF}", '', $line), "\r\n");

        if ($line === '' || str_contains($line, "\0")) {
            throw new RuntimeException('That file does not look like a CSV with a header row.');
        }

        $header = [];
        $delimiter = ',';

        foreach ([',', ';', "\t"] as $candidate) {
            $fields = str_getcsv($line, $candidate, '"', '');

            if (count($fields) > count($header)) {
                $header = $fields;
                $delimiter = $candidate;
            }
        }

        $header = array_map(fn (?string $name): string => $this->utf8(trim((string) $name)), $header);
        $links = preg_grep('~^https?://~i', $header) ?: [];

        if ($links === []) {
            return [$header, $delimiter, self::guess($header)];
        }

        rewind($handle);

        // A byte order mark would otherwise stick to the first link.
        if (fread($handle, 3) !== "\u{FEFF}") {
            rewind($handle);
        }

        return [array_fill(0, count($header), ''), $delimiter, ['url' => (int) array_key_first($links)]];
    }

    /**
     * The next non-empty row, or null at the end.
     *
     * @param  resource  $handle
     * @return list<string>|null
     */
    private function row($handle, string $delimiter): ?array
    {
        while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if ($row !== [null]) {
                return array_map(fn (?string $value): string => $this->utf8((string) $value), $row);
            }
        }

        return null;
    }

    private function utf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }
}
