<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Unpacks the ZIP that Pocket's export downloaded as: one or more CSV
 * files (part_000000.csv, part_000001.csv, …) and an annotations folder
 * of JSON, which Docket does not import.
 *
 * Only the CSV files are written out, under names Docket chooses, so a
 * path inside the archive can never place a file anywhere else. The
 * bytes actually written are counted against a cap, whatever sizes the
 * archive claims, so a small upload cannot unpack into a full disk.
 */
class PocketExportArchive
{
    /**
     * More entries than this is not a Pocket export.
     */
    public const MAX_ENTRIES = 2000;

    protected const WRITE_FAILED = 'Docket could not unpack the whole upload: the server may be out of disk space. Free some space, then upload it again.';

    public static function supported(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /**
     * Whether the file starts like a ZIP archive.
     */
    public static function isZip(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $magic = (string) fread($handle, 4);
        fclose($handle);

        return $magic === "PK\x03\x04";
    }

    /**
     * Write the archive's CSV files into $directory, in Pocket's part order.
     *
     * @return array<string, string> the name in the archive => the path written
     *
     * @throws RuntimeException when the archive cannot be read, holds no
     *                          CSV file or unpacks past the size cap
     */
    public function extractCsvFiles(string $zipPath, string $directory): array
    {
        if (! self::supported()) {
            throw new RuntimeException('This server\'s PHP has no zip extension. Unzip the Pocket export and upload its CSV files one at a time.');
        }

        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Docket could not open that zip file. Upload the zip from Pocket\'s export, or the CSV inside it.');
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('That zip holds too many files to be a Pocket export.');
            }

            $entries = [];

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);

                if ($this->isPocketCsv($name)) {
                    $entries[$name] = $index;
                }
            }

            if ($entries === []) {
                throw new RuntimeException('That zip has no CSV file in it. Upload the zip from Pocket\'s export.');
            }

            uksort($entries, 'strnatcasecmp');

            if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
                throw new RuntimeException('Docket could not unpack the upload. Check that storage/app is writable.');
            }

            $budget = (int) config('docket.import.max_unzipped_kb') * 1024;
            $paths = [];

            $position = 0;

            foreach ($entries as $name => $index) {
                $target = $directory.'/part-'.str_pad((string) $position++, 4, '0', STR_PAD_LEFT).'.csv';
                $budget -= $this->copyEntry($zip, $index, $target, $budget);
                $paths[(string) $name] = $target;
            }

            return $paths;
        } finally {
            $zip->close();
        }
    }

    /**
     * A CSV file outside macOS's resource-fork folder and the annotations.
     */
    protected function isPocketCsv(string $name): bool
    {
        $name = str_replace('\\', '/', $name);

        return str_ends_with(strtolower($name), '.csv')
            && ! str_starts_with($name, '__MACOSX/')
            && ! str_contains($name, '/__MACOSX/')
            && ! str_contains('/'.strtolower($name), '/annotations/')
            && ! str_starts_with(basename($name), '._');
    }

    /**
     * Stream one entry to $target, stopping once $budget bytes are used.
     *
     * @return int the bytes written
     */
    protected function copyEntry(ZipArchive $zip, int $index, string $target, int $budget): int
    {
        $source = $zip->getStreamIndex($index);
        $output = $this->openTarget($target);

        if ($source === false || $output === false) {
            throw new RuntimeException('Docket could not unpack the upload. Check that storage/app is writable.');
        }

        $written = 0;

        try {
            while (! feof($source)) {
                $chunk = (string) fread($source, 1024 * 1024);
                $written += strlen($chunk);

                if ($written > $budget) {
                    throw new RuntimeException(sprintf(
                        'That zip unpacks to more than %d MB of CSV. Unzip it and upload the CSV files one at a time.',
                        intdiv((int) config('docket.import.max_unzipped_kb'), 1024),
                    ));
                }

                // A full disk or quota would otherwise leave a cut-off CSV
                // that imports as if it were the whole export.
                if ($chunk !== '' && @fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException(self::WRITE_FAILED);
                }
            }

            if (! @fflush($output)) {
                throw new RuntimeException(self::WRITE_FAILED);
            }
        } finally {
            fclose($source);
            fclose($output);
        }

        return $written;
    }

    /**
     * @return resource|false
     */
    protected function openTarget(string $target)
    {
        return @fopen($target, 'wb');
    }
}
