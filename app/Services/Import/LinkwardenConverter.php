<?php

namespace App\Services\Import;

use App\Services\ImportResult;
use RuntimeException;

/**
 * Linkwarden's export: the account as one JSON object, its links inside their
 * collections. A link's description becomes its note. Its copies of the pages
 * are not imported: each link is fetched again.
 *
 * @since 0.23.0
 */
class LinkwardenConverter implements ImportConverter
{
    /** Where links with no collection go: no list here. */
    private const UNSORTED = 'Unorganized';

    /**
     * @since 0.23.0
     */
    public function __construct(private readonly JsonArrayReader $reader) {}

    /**
     * Whether the file is shaped like Linkwarden's export.
     *
     * @since 0.23.0
     *
     * @param  resource  $handle
     */
    public function recognises($handle): bool
    {
        foreach ($this->reader->walk($handle, ['collections', '*'], ['links', 'rssSubscriptions', 'members']) as $collection) {
            return isset($collection['name']) && (array_key_exists('links', $collection) || array_key_exists('parentId', $collection));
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

            foreach ($this->reader->walk($handle, ['collections', '*'], ['links', 'rssSubscriptions', 'members']) as $collection) {
                $unsorted = ($collection['name'] ?? null) === self::UNSORTED && ($collection['parentId'] ?? null) === null;
                $paths->add($collection['id'] ?? null, $unsorted ? '' : ($collection['name'] ?? null), $collection['parentId'] ?? null);
            }

            rewind($handle);
            $pinned = [];

            foreach ($this->reader->walk($handle, ['pinnedLinks', '*'], ['tags', 'collection']) as $link) {
                if (is_int($link['id'] ?? null)) {
                    $pinned[$link['id']] = true;
                }
            }

            rewind($handle);

            foreach ($this->reader->walk($handle, ['collections', '*', 'links', '*']) as $link) {
                $url = $link['url'] ?? null;

                // An uploaded file has no address to save.
                if (! is_string($url) || trim($url) === '') {
                    $result->noLink++;

                    continue;
                }

                $tags = array_map(fn (mixed $tag): mixed => is_array($tag) ? ($tag['name'] ?? null) : null, (array) ($link['tags'] ?? []));
                $list = $paths->name($link['collectionId'] ?? null);
                $title = is_string($link['name'] ?? null) ? html_entity_decode($link['name'], ENT_QUOTES | ENT_HTML5) : '';

                $rows->add([
                    'url' => $url,
                    'title' => $title,
                    'note' => is_string($link['description'] ?? null) ? html_entity_decode($link['description'], ENT_QUOTES | ENT_HTML5) : '',
                    'added_at' => $link['importDate'] ?? ($link['createdAt'] ?? null),
                    'tags' => array_values(array_filter($tags, 'is_string')),
                    'lists' => $list === null ? [] : [$list],
                    'favourite' => (is_int($link['id'] ?? null) && isset($pinned[$link['id']])) || ! empty($link['pinnedBy']),
                ]);
            }
        } finally {
            fclose($handle);
        }
    }
}
