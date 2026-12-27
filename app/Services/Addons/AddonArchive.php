<?php

namespace App\Services\Addons;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use ZipArchive;

final class AddonArchive
{
    public const MAX_BYTES = 16_777_216;

    private const MAX_EXPANDED_BYTES = 67_108_864;

    private const MAX_ENTRIES = 4000;

    public function __construct(private readonly Filesystem $files) {}

    public function extract(string $archive, string $stage): Manifest
    {
        $zip = new ZipArchive();
        if (filesize($archive) > self::MAX_BYTES || $zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Choose a valid add-on ZIP of 16 MB or less.');
        }

        try {
            $id = explode('/', $zip->getNameIndex(0) ?: '')[0];
            if (! Manifest::validId($id) || $zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('The ZIP must contain one top-level add-on folder.');
            }

            $total = 0;
            $seen = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'] ?? '';
                $path = rtrim($name, '/');
                $key = strtolower($path);
                $directory = str_ends_with($name, '/');
                if (! str_starts_with($name, $id.'/') || isset($seen[$key])
                    || strlen($path) > 512 || str_contains($name, '\\') || str_contains($name, ':')
                    || preg_match('/[\x00-\x1f\x7f]/', $name) !== 0
                    || preg_match('#(?:^|/)\.{1,2}(?:/|$)#', $path)
                    || str_contains($name, '//') || $this->specialEntry($zip, $i)) {
                    throw new RuntimeException('The ZIP contains an unsafe path or file type.');
                }
                $seen[$key] = true;
                $size = $entry['size'] ?? 0;
                $total += $size;
                if ($total > self::MAX_EXPANDED_BYTES) {
                    throw new RuntimeException('The ZIP expands beyond the allowed size.');
                }

                $target = $stage.'/'.$path;
                $this->files->ensureDirectoryExists($directory ? $target : dirname($target), 0755);
                if (! $directory) {
                    $this->copyEntry($zip, $name, $target, $size);
                }
            }

            return Manifest::read($stage.'/'.$id, $id);
        } finally {
            $zip->close();
        }
    }

    private function specialEntry(ZipArchive $zip, int $index): bool
    {
        return $zip->getExternalAttributesIndex($index, $system, $attributes)
            && $system === ZipArchive::OPSYS_UNIX
            && ! in_array(($attributes >> 16) & 0170000, [0, 0040000, 0100000], true);
    }

    private function copyEntry(ZipArchive $zip, string $name, string $target, int $size): void
    {
        $input = $zip->getStream($name);
        if ($input === false) {
            throw new RuntimeException('An add-on file could not be read from the ZIP.');
        }

        try {
            $output = @fopen($target, 'xb');
            if ($output === false) {
                throw new RuntimeException('An add-on file could not be staged.');
            }

            try {
                if (stream_copy_to_stream($input, $output, $size + 1) !== $size || ! feof($input)) {
                    throw new RuntimeException('An add-on file was incomplete.');
                }
            } finally {
                fclose($output);
            }
        } finally {
            fclose($input);
        }
    }
}
