<?php

namespace App\Services\Restore;

use RuntimeException;
use ZipArchive;

/**
 * An export zip being restored, treated as hostile. Nothing is ever
 * unpacked by the archive's own names: entries of the two expected shapes are
 * copied, one at a time, to paths Docket chooses, counting what is written.
 *
 * @since 0.23.0
 */
class DocketZip
{
    public const LINKS = 'links.json';

    public const SETTINGS = 'settings.json';

    private const ENTRY = '~^files/[0-9]{1,18}/document\.pdf$~D';

    private const CHUNK = 65536;

    private const DAMAGED = 'That zip is damaged or cut off. Download the export again, or make a new one.';

    /**
     * Whether the file is a zip with links.json and settings.json at its root.
     *
     * @since 0.23.0
     */
    public static function recognises(string $path): bool
    {
        if (! class_exists(ZipArchive::class) || @file_get_contents($path, false, null, 0, 4) !== "PK\x03\x04") {
            return false;
        }

        // A damaged export still starts with links.json, and should be reported as one.
        $head = (string) @file_get_contents($path, false, null, 30, strlen(self::LINKS));
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return $head === self::LINKS;
        }

        $found = $zip->locateName(self::LINKS) !== false && $zip->locateName(self::SETTINGS) !== false;
        $zip->close();

        return $found;
    }

    /**
     * @since 0.23.0
     *
     * @throws RuntimeException when it cannot be opened
     */
    public function open(string $path): ZipArchive
    {
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException(self::DAMAGED);
        }

        return $zip;
    }

    /**
     * Check the whole directory before anything is read.
     *
     * @since 0.23.0
     *
     * @param  float|null  $free  bytes of disk space, when the host says
     *
     * @throws RuntimeException naming what is wrong with it
     */
    public function check(string $path, ?float $free = null): void
    {
        $zip = $this->open($path);

        try {
            if ($zip->numFiles > (int) config('docket.restore.max_entries')) {
                throw new RuntimeException('That zip holds too many files to be a Docket export.');
            }

            $total = 0;
            $names = [];

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $name = (string) ($stat['name'] ?? '');

                if ($stat === false || isset($names[$name]) || (! in_array($name, [self::LINKS, self::SETTINGS], true) && preg_match(self::ENTRY, $name) !== 1) || $this->isLink($zip, $index)) {
                    throw new RuntimeException('That zip holds something a Docket export never does, so none of it was restored.');
                }

                $names[$name] = true;
                $size = (int) $stat['size'];
                $total += $size;

                if ($size > $this->limit($name)
                    || ($size > 10 * 1048576 && $size > (int) $stat['comp_size'] * (int) config('docket.restore.max_ratio'))) {
                    throw new RuntimeException('A file in that zip unpacks to far more than a Docket export would, so none of it was restored.');
                }
            }

            if (! isset($names[self::LINKS], $names[self::SETTINGS])) {
                throw new RuntimeException('That zip has no links.json and settings.json, so it is not a Docket export.');
            }

            if ($total > (int) config('docket.restore.max_total_kb') * 1024) {
                throw new RuntimeException('That zip unpacks to more than Docket will restore.');
            }

            // Files are copied while the zip is still here, and the JSON is split into a second copy.
            $needed = $total + (int) ($zip->statName(self::LINKS)['size'] ?? 0) + (int) ($zip->statName(self::SETTINGS)['size'] ?? 0) + 20 * 1048576;

            if ($free !== null && $free < $needed) {
                throw new RuntimeException(sprintf('There is not enough disk space to restore that export: it needs about %d MB.', (int) ceil($needed / 1048576)));
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Copy links.json and settings.json into $folder.
     *
     * @since 0.23.0
     *
     * @throws RuntimeException when either is damaged
     */
    public function unpack(string $path, string $folder): void
    {
        $zip = $this->open($path);

        try {
            foreach ([self::LINKS, self::SETTINGS] as $name) {
                if (! $this->extract($zip, $name, $folder.'/'.$name)) {
                    throw new RuntimeException("That zip is damaged: its {$name} cannot be read. Download the export again, or make a new one.");
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Copy one entry to $target, checking its length and checksum.
     *
     * @since 0.23.0
     *
     * @return bool false when the entry is missing, damaged or too large
     *
     * @throws RuntimeException when $target cannot be written
     */
    public function extract(ZipArchive $zip, string $name, string $target): bool
    {
        $stat = $zip->statName($name);
        $source = $stat === false ? false : @$zip->getStream($name);

        if ($stat === false || $source === false) {
            return false;
        }

        $output = @fopen($target, 'wb');

        if ($output === false) {
            fclose($source);

            throw new RuntimeException('Docket could not unpack the export: check that storage/app is writable.');
        }

        $limit = min($this->limit($name), (int) $stat['size']);
        $hash = hash_init('crc32b');
        $written = 0;

        try {
            while (! feof($source)) {
                $chunk = @fread($source, self::CHUNK);

                if ($chunk === false || ($written += strlen($chunk)) > $limit) {
                    return false;
                }

                hash_update($hash, $chunk);
                $this->write($output, $chunk);

                if ($chunk === '') {
                    break;
                }
            }
        } finally {
            fclose($source);
            fclose($output);
        }

        return $written === (int) $stat['size'] && (int) hexdec(hash_final($hash)) === ((int) $stat['crc'] & 0xFFFFFFFF);
    }

    /**
     * @param  resource  $handle
     */
    protected function write($handle, string $chunk): void
    {
        if ($chunk !== '' && @fwrite($handle, $chunk) !== strlen($chunk)) {
            throw new RuntimeException('Docket could not unpack the export: the server may be out of disk space. Free some space, then restore it again.');
        }
    }

    private function limit(string $name): int
    {
        return (int) config($name === self::LINKS ? 'docket.restore.max_json_kb' : 'docket.restore.max_file_kb') * 1024;
    }

    private function isLink(ZipArchive $zip, int $index): bool
    {
        return $zip->getExternalAttributesIndex($index, $system, $attributes)
            && $system === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000;
    }
}
