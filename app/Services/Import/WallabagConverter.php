<?php

namespace App\Services\Import;

use App\Services\ImportResult;
use RuntimeException;

/**
 * wallabag's JSON export. Its copy of the article text is not imported:
 * each link is fetched again.
 *
 * @since 0.22.0
 */
class WallabagConverter implements ImportConverter
{
    public function __construct(private readonly JsonArrayReader $reader) {}

    /**
     * @since 0.22.0
     */
    public function convert(string $source, ImportRows $rows, ImportResult $result, array $options = []): void
    {
        $handle = @fopen($source, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        try {
            foreach ($this->reader->objects($handle) as $entry) {
                $tags = array_map(fn (mixed $tag): mixed => is_array($tag) ? ($tag['label'] ?? null) : $tag, (array) ($entry['tags'] ?? []));

                $rows->add([
                    'url' => $entry['url'] ?? ($entry['given_url'] ?? ''),
                    'title' => $entry['title'] ?? '',
                    'added_at' => $entry['created_at'] ?? null,
                    'tags' => array_values(array_filter($tags, 'is_string')),
                    'archived' => (bool) ($entry['is_archived'] ?? false),
                    'favourite' => (bool) ($entry['is_starred'] ?? false),
                    'archived_at' => $entry['archived_at'] ?? null,
                    'favourited_at' => $entry['starred_at'] ?? null,
                ]);
            }
        } finally {
            fclose($handle);
        }
    }
}
