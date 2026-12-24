<?php

namespace App\Services\Import;

use App\Services\ImportResult;
use RuntimeException;

/**
 * The Netscape bookmarks HTML file that browsers, Raindrop, Linkwarden and
 * Karakeep export. Folders become reading lists, nested ones named
 * "Parent/Child". The file is scanned, never rendered.
 *
 * @since 0.22.0
 */
class BookmarksConverter implements ImportConverter
{
    private const CHUNK = 65536;

    /** Icons are stored inline, so one entry can be large. */
    private const MAX_ENTRY_BYTES = 8 * 1024 * 1024;

    private const TOKEN = '~<(h3|a)\b((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>(.*?)</\1\s*>|<(/?)dl\b[^>]*+>~is';

    /**
     * Whether the start of a file is a bookmarks export.
     *
     * @since 0.22.0
     */
    public static function recognises(string $head): bool
    {
        return stripos($head, 'NETSCAPE-Bookmark-file') !== false
            || (stripos($head, '<dl') !== false && stripos($head, '<dt') !== false);
    }

    /**
     * @since 0.22.0
     */
    public function convert(string $source, ImportRows $rows, ImportResult $result, array $options = []): void
    {
        $handle = @fopen($source, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        /** @var list<string> $folders */
        $folders = [];
        $heading = '';
        $buffer = '';

        try {
            while (($chunk = fread($handle, self::CHUNK)) !== false && $chunk !== '') {
                $buffer .= $chunk;
                $at = 0;

                while (preg_match(self::TOKEN, $buffer, $match, PREG_OFFSET_CAPTURE, $at) === 1) {
                    $at = $match[0][1] + strlen($match[0][0]);
                    $tag = strtolower($match[1][0]);

                    if ($tag === 'h3') {
                        $heading = $this->text($match[3][0]);
                    } elseif ($tag === 'a') {
                        $this->add($rows, $this->attributes($match[2][0]), $this->text($match[3][0]), $folders);
                    } elseif ($match[4][0] === '/') {
                        array_pop($folders);
                    } else {
                        $folders[] = $heading;
                        $heading = '';
                    }
                }

                if (preg_last_error() !== PREG_NO_ERROR) {
                    throw new RuntimeException(__(':app could not read that bookmarks file.'));
                }

                // Keep only what may be the start of an unfinished entry.
                $buffer = substr($buffer, $at);
                $open = preg_match('~<(?:a|h3)\b~i', $buffer, $start, PREG_OFFSET_CAPTURE) === 1
                    ? $start[0][1]
                    : strrpos($buffer, '<');
                $buffer = $open === false ? '' : substr($buffer, $open);

                if (strlen($buffer) > self::MAX_ENTRY_BYTES) {
                    throw new RuntimeException('One entry in that bookmarks file is too large to import.');
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  array<string, string>  $attributes
     * @param  list<string>  $folders
     */
    private function add(ImportRows $rows, array $attributes, string $title, array $folders): void
    {
        $list = implode('/', array_filter($folders, fn (string $folder): bool => $folder !== ''));

        $rows->add([
            'url' => $attributes['href'] ?? '',
            'title' => $title,
            'added_at' => $attributes['add_date'] ?? null,
            'tags' => array_values(array_filter(array_map('trim', explode(',', $attributes['tags'] ?? '')))),
            'lists' => $list === '' ? [] : [$list],
        ]);
    }

    /**
     * @return array<string, string> lower-cased names
     */
    private function attributes(string $source): array
    {
        preg_match_all('~([\w-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~', $source, $matches, PREG_SET_ORDER);
        $attributes = [];

        foreach ($matches as $match) {
            // Whichever of the three quoting forms matched is the only one filled.
            $attributes[strtolower($match[1])] = $this->decode(($match[2] ?? '').($match[3] ?? '').($match[4] ?? ''));
        }

        return $attributes;
    }

    private function text(string $html): string
    {
        return trim($this->decode(strip_tags($html)));
    }

    private function decode(string $value): string
    {
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
