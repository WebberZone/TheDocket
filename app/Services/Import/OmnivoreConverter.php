<?php

namespace App\Services\Import;

use App\Services\ImportResult;
use App\Services\PocketExportArchive;
use Closure;
use RuntimeException;
use ZipArchive;

/**
 * Omnivore's export: a ZIP of metadata_*.json batches, or one such file.
 * Only the metadata and the highlight files are read, the latter matched by
 * the link's slug. Nothing in the ZIP is written out under a name the ZIP
 * chose, and the article copies are left alone.
 *
 * @since 0.22.0
 */
class OmnivoreConverter implements ImportConverter
{
    /** A library has a content file and a highlights file per link. */
    private const MAX_ENTRIES = 200000;

    private const METADATA = '~(?:^|/)metadata_[^/]*\.json$~i';

    private const HIGHLIGHTS = '~(?:^|/)highlights/([^/]+)\.md$~i';

    /** A longer highlights file is left behind. */
    private const MAX_HIGHLIGHT_BYTES = 1024 * 1024;

    public function __construct(
        private readonly JsonArrayReader $reader,
        private readonly PocketExportArchive $archive,
    ) {}

    /**
     * Whether a ZIP holds Omnivore's metadata files.
     *
     * @since 0.22.0
     */
    public static function recognisesZip(string $path): bool
    {
        if (! PocketExportArchive::supported()) {
            return false;
        }

        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            for ($index = 0; $index < min($zip->numFiles, self::MAX_ENTRIES); $index++) {
                if (preg_match(self::METADATA, (string) $zip->getNameIndex($index)) === 1) {
                    return true;
                }
            }

            return false;
        } finally {
            $zip->close();
        }
    }

    /**
     * @since 0.22.0
     */
    public function convert(string $source, ImportRows $rows, ImportResult $result, array $options = []): void
    {
        if (! PocketExportArchive::isZip($source)) {
            $handle = @fopen($source, 'rb');

            if ($handle === false) {
                throw new RuntimeException('Could not read the import file.');
            }

            try {
                $this->read($handle, $rows, $result);
            } finally {
                fclose($handle);
            }

            return;
        }

        $zip = new ZipArchive();

        if ($zip->open($source, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException(__(':app could not open that zip file.'));
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('That zip holds too many files to import.');
            }

            $budget = $this->archive->budget();
            $metadata = [];
            $highlights = [];

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);

                if (preg_match(self::HIGHLIGHTS, $name, $match) === 1) {
                    if ((int) ($zip->statIndex($index)['size'] ?? 0) > 0) {
                        $highlights[$match[1]] = $index;
                    }
                } elseif (preg_match(self::METADATA, $name) === 1) {
                    $metadata[] = $index;
                }
            }

            $unmatched = $highlights;

            // The highlights of one link, read when its metadata is.
            $find = function (string $slug, bool $deleted) use ($zip, $highlights, $result, &$unmatched, &$budget): array {
                if (! isset($highlights[$slug], $unmatched[$slug])) {
                    return [];
                }

                unset($unmatched[$slug]);

                if ($deleted) {
                    $result->highlightsDeleted++;

                    return [];
                }

                $copy = $this->unpack($zip, $highlights[$slug], min($budget, self::MAX_HIGHLIGHT_BYTES), $budget);

                if ($copy === null) {
                    $result->highlightsUnreadable++;

                    return [];
                }

                $found = $this->highlights((string) stream_get_contents($copy));
                fclose($copy);

                if ($found === []) {
                    $result->highlightsEmpty++;
                }

                return $found;
            };

            foreach ($metadata as $index) {
                $copy = $this->unpack($zip, $index, $budget, $budget)
                    ?? throw new RuntimeException('That zip unpacks to too much data to import.');

                try {
                    $this->read($copy, $rows, $result, $find);
                } finally {
                    fclose($copy);
                }
            }

            $result->highlightsUnmatched += count($unmatched);
        } finally {
            $zip->close();
        }
    }

    /**
     * Unpack one entry, counting the bytes actually unpacked against the
     * budget.
     *
     * @return resource|null null when it is larger than $limit
     */
    private function unpack(ZipArchive $zip, int $index, int $limit, int &$budget)
    {
        $entry = $zip->getStreamIndex($index);
        $copy = fopen('php://temp', 'w+b');

        if ($entry === false || $copy === false) {
            throw new RuntimeException(__(':app could not read that zip file.'));
        }

        $bytes = (int) stream_copy_to_stream($entry, $copy, $limit + 1);
        fclose($entry);
        $budget = max(0, $budget - $bytes);

        if ($bytes > $limit) {
            fclose($copy);

            return null;
        }

        rewind($copy);

        return $copy;
    }

    /**
     * Each block quote is a highlight, and the text after it its note. Tag
     * lines and Omnivore's own links are dropped.
     *
     * @return list<array{quote: string, note: string}>
     */
    private function highlights(string $markdown): array
    {
        $highlights = [];
        $quoting = false;

        // Without /u, \R also matches a byte inside many non-Latin characters.
        foreach (preg_split('/\R/u', mb_scrub($markdown, 'UTF-8')) ?: [] as $line) {
            $line = trim((string) preg_replace('~\[[^\]]*\]\(https?://(?:www\.)?omnivore\.[^)]*\)~i', '', $line));

            if (str_starts_with($line, '>')) {
                if (! $quoting) {
                    $highlights[] = ['quote' => '', 'note' => ''];
                    $quoting = true;
                }

                $highlights[array_key_last($highlights)]['quote'] .= ' '.$this->plain(ltrim($line, '> '));

                continue;
            }

            $quoting = false;

            if ($highlights !== [] && preg_match('/^(?:#[^\s#]+\s*)+$/u', $line) !== 1) {
                $highlights[array_key_last($highlights)]['note'] .= "\n".$this->plain($line);
            }
        }

        $highlights = array_map(fn (array $highlight): array => [
            'quote' => trim((string) preg_replace('/\s+/u', ' ', $highlight['quote'])),
            'note' => trim($highlight['note']),
        ], $highlights);

        return array_values(array_filter($highlights, fn (array $highlight): bool => $highlight['quote'] !== ''));
    }

    /**
     * The words of a line of Markdown, so a quote can be found in the article.
     */
    private function plain(string $line): string
    {
        $line = (string) preg_replace('/!?\[([^\]]*)\]\([^)]*\)/', '$1', $line);
        $line = (string) preg_replace('/\*\*|__|`/', '', $line);

        return (string) preg_replace('/\\\\([[:punct:]])/', '$1', $line);
    }

    /**
     * @param  resource  $handle
     * @param  (Closure(string, bool): list<array{quote: string, note: string}>)|null  $highlights
     */
    private function read($handle, ImportRows $rows, ImportResult $result, ?Closure $highlights = null): void
    {
        foreach ($this->reader->objects($handle) as $link) {
            $state = is_string($link['state'] ?? null) ? strtolower($link['state']) : '';

            $slug = is_string($link['slug'] ?? null) ? $link['slug'] : null;
            $deleted = $state === 'deleted';
            $found = $highlights !== null && $slug !== null ? $highlights($slug, $deleted) : [];

            if ($deleted) {
                continue;
            }

            // A link with no address makes no row, so nothing carries these.
            if (! is_scalar($link['url'] ?? null) || trim((string) $link['url']) === '') {
                $result->highlightsInvalid += count($found);
            }

            $labels = array_map(fn (mixed $label): mixed => is_array($label) ? ($label['name'] ?? null) : $label, (array) ($link['labels'] ?? []));
            $progress = $link['readingProgress'] ?? ($link['readingProgressPercent'] ?? null);

            $rows->add([
                'url' => $link['url'] ?? '',
                'title' => $link['title'] ?? '',
                'added_at' => $link['savedAt'] ?? ($link['createdAt'] ?? null),
                'tags' => array_values(array_filter($labels, 'is_string')),
                'archived' => $state === 'archived' || ($link['isArchived'] ?? false) === true || ! empty($link['archivedAt']),
                'progress' => is_numeric($progress) ? $progress / 100 : null,
                'archived_at' => $link['archivedAt'] ?? null,
                'highlights' => $found,
            ]);
        }
    }
}
