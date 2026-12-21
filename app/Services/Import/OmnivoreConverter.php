<?php

namespace App\Services\Import;

use App\Services\ImportResult;
use App\Services\PocketExportArchive;
use RuntimeException;
use ZipArchive;

/**
 * Omnivore's export: a ZIP of metadata_*.json batches, or one such file.
 * Only the metadata is read. Nothing in the ZIP is written out under a name
 * the ZIP chose, and the article copies and highlights are left alone:
 * highlights are only counted.
 *
 * @since 0.22.0
 */
class OmnivoreConverter implements ImportConverter
{
    /** A library has a content file and a highlights file per link. */
    private const MAX_ENTRIES = 200000;

    private const METADATA = '~(?:^|/)metadata_[^/]*\.json$~i';

    private const HIGHLIGHTS = '~(?:^|/)highlights/[^/]+\.md$~i';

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
                $this->read($handle, $rows);
            } finally {
                fclose($handle);
            }

            return;
        }

        $zip = new ZipArchive();

        if ($zip->open($source, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Docket could not open that zip file.');
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('That zip holds too many files to import.');
            }

            $budget = $this->archive->budget();

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);

                if (preg_match(self::HIGHLIGHTS, $name) === 1) {
                    $result->highlights += (int) ($zip->statIndex($index)['size'] ?? 0) > 0 ? 1 : 0;
                } elseif (preg_match(self::METADATA, $name) === 1) {
                    $budget -= $this->readEntry($zip, $index, $rows, $budget);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Read one metadata file, counting the bytes actually unpacked.
     *
     * @return int the bytes read
     */
    private function readEntry(ZipArchive $zip, int $index, ImportRows $rows, int $budget): int
    {
        $entry = $zip->getStreamIndex($index);
        $copy = fopen('php://temp', 'w+b');

        if ($entry === false || $copy === false) {
            throw new RuntimeException('Docket could not read that zip file.');
        }

        try {
            $bytes = (int) stream_copy_to_stream($entry, $copy, $budget + 1);

            if ($bytes > $budget) {
                throw new RuntimeException('That zip unpacks to too much data to import.');
            }

            rewind($copy);
            $this->read($copy, $rows);

            return $bytes;
        } finally {
            fclose($entry);
            fclose($copy);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function read($handle, ImportRows $rows): void
    {
        foreach ($this->reader->objects($handle) as $link) {
            $state = is_string($link['state'] ?? null) ? strtolower($link['state']) : '';

            if ($state === 'deleted') {
                continue;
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
            ]);
        }
    }
}
