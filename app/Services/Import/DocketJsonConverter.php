<?php

namespace App\Services\Import;

use App\Models\Item;
use App\Services\ImportResult;
use RuntimeException;

/**
 * Docket's own JSON export. Article text is not carried over: each link is
 * fetched again, so it passes the sanitiser and its images are stored. An
 * article that came by email has nowhere to be fetched from, so its HTML is
 * carried, to be sanitised again.
 *
 * @since 0.22.0
 */
class DocketJsonConverter implements ImportConverter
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
            foreach ($this->reader->objects($handle) as $item) {
                $strings = fn (mixed $values): array => array_values(array_filter((array) $values, 'is_string'));

                $email = ($item['source'] ?? '') === 'email' && is_string($item['content_html'] ?? null)
                    ? ['html' => $item['content_html'], 'site_name' => is_string($item['site_name'] ?? null) ? $item['site_name'] : '']
                    : null;

                $url = $item['url'] ?? '';
                $id = $item['placeholder_id'] ?? null;

                if (is_string($id) && preg_match('/^[a-z0-9]+$/i', $id) === 1) {
                    // Without its file or text there is nothing to bring back.
                    if ($email === null) {
                        $result->invalid++;

                        continue;
                    }

                    $url = 'https://'.Item::EMAIL_HOST.'/'.$id;
                }

                $rows->add([
                    'email' => $email,
                    'url' => $url,
                    'title' => $item['title'] ?? '',
                    'added_at' => $item['added_at'] ?? null,
                    'tags' => $strings($item['tags'] ?? []),
                    'lists' => $strings($item['lists'] ?? []),
                    'archived' => ($item['status'] ?? '') === 'archived',
                    'favourite' => ($item['is_favourite'] ?? false) === true,
                    'progress' => $item['read_progress'] ?? null,
                    'archived_at' => $item['archived_at'] ?? null,
                    'favourited_at' => $item['favourited_at'] ?? null,
                    'last_read_at' => $item['last_read_at'] ?? null,
                    'highlights' => array_values(array_filter((array) ($item['highlights'] ?? []), 'is_array')),
                ]);
            }
        } finally {
            fclose($handle);
        }
    }
}
