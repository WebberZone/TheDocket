<?php

namespace App\Services\Import;

use App\Services\ImportResult;
use RuntimeException;

/**
 * Karakeep's JSON export: bookmarks, then the lists they are in. Smart lists
 * are searches rather than collections, so they are left out, as are text
 * bookmarks. The note on a link comes with it.
 *
 * @since 0.23.0
 */
class KarakeepConverter implements ImportConverter
{
    /**
     * @since 0.23.0
     */
    public function __construct(private readonly JsonArrayReader $reader) {}

    /**
     * Whether the file is shaped like Karakeep's export.
     *
     * @since 0.23.0
     *
     * @param  resource  $handle
     */
    public function recognises($handle): bool
    {
        foreach ($this->reader->walk($handle, ['bookmarks', '*']) as $bookmark) {
            return array_key_exists('content', $bookmark) && array_key_exists('tags', $bookmark);
        }

        return false;
    }

    /**
     * @since 0.23.0
     */
    public function convert(string $source, ImportRows $rows, ImportResult $result, array $options = []): void
    {
        $handle = @fopen($source, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        try {
            $paths = new CollectionPaths();
            $smart = [];

            foreach ($this->reader->section($handle, 'lists') as $list) {
                $paths->add($list['id'] ?? null, $list['name'] ?? null, $list['parentId'] ?? null);

                if (($list['type'] ?? null) === 'smart' && is_string($list['id'] ?? null)) {
                    $smart[$list['id']] = true;
                }
            }

            rewind($handle);

            foreach ($this->reader->section($handle, 'bookmarks') as $bookmark) {
                $content = $bookmark['content'] ?? null;
                $url = is_array($content) && ($content['type'] ?? null) === 'link' ? ($content['url'] ?? null) : null;

                if (! is_string($url) || trim($url) === '') {
                    $result->noLink++;

                    continue;
                }

                $lists = [];

                foreach ((array) ($bookmark['lists'] ?? []) as $id) {
                    if (is_string($id) && ! isset($smart[$id]) && ($name = $paths->name($id)) !== null) {
                        $lists[] = $name;
                    }
                }

                $rows->add([
                    'url' => $url,
                    'title' => $bookmark['title'] ?? '',
                    'note' => $bookmark['note'] ?? '',
                    'added_at' => $bookmark['createdAt'] ?? null,
                    'tags' => array_values(array_filter((array) ($bookmark['tags'] ?? []), 'is_string')),
                    'lists' => $lists,
                    'archived' => ($bookmark['archived'] ?? false) === true,
                ]);
            }
        } finally {
            fclose($handle);
        }
    }
}
