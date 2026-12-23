<?php

namespace App\Services\Export;

use RuntimeException;

/**
 * Writes a zip by appending to it, so a big one can be built a slice at a
 * time: ZipArchive rewrites the whole archive each time it is closed. Entries
 * are stored uncompressed (images and PDFs barely shrink), and the directory
 * is Zip64, so there is no limit of 65,535 files or 4 GB.
 *
 * The directory records wait in a second file until finish() appends them.
 *
 * @since 0.23.0
 */
class ZipWriter
{
    private const CHUNK = 1048576;

    private const MAX_32 = 0xFFFFFFFF;

    private const WRITE_FAILED = 'Docket could not write the whole export: the server may be out of disk space.';

    /** Offsets from here on are written in the Zip64 field. */
    protected int $largeOffset = self::MAX_32;

    /** @var resource */
    private $zip;

    /** @var resource */
    private $directory;

    private int $count;

    /**
     * Open for appending, dropping anything past the last position saved.
     *
     * @since 0.23.0
     *
     * @param  array{zip: int, directory: int, count: int}|null  $position
     */
    public function open(string $path, ?array $position = null): void
    {
        $position ??= ['zip' => 0, 'directory' => 0, 'count' => 0];
        $this->zip = $this->reopen($path, $position['zip']);
        $this->directory = $this->reopen($path.'.directory', $position['directory']);
        $this->count = $position['count'];
    }

    /**
     * @since 0.23.0
     *
     * @param  resource  $source  read to its end
     */
    public function add(string $name, $source): void
    {
        $offset = (int) ftell($this->zip);
        $time = $this->dosTime();
        $header = fn (int $crc, int $size): string => pack('VvvvVVVVvv', 0x04034B50, 45, 0x0800, 0, $time, $crc, $size, $size, strlen($name), 0).$name;
        $this->write($this->zip, $header(0, 0));
        $hash = hash_init('crc32b');
        $size = 0;

        while (! feof($source)) {
            $chunk = fread($source, self::CHUNK);

            if ($chunk === false) {
                throw new RuntimeException('Docket could not read one of the saved files.');
            }

            hash_update($hash, $chunk);
            $size += strlen($chunk);
            $this->write($this->zip, $chunk);
        }

        if ($size >= self::MAX_32) {
            throw new RuntimeException('One file is too large for the export.');
        }

        $crc = (int) hexdec(hash_final($hash));
        $end = (int) ftell($this->zip);
        fseek($this->zip, $offset);
        $this->write($this->zip, $header($crc, $size));
        fseek($this->zip, $end);

        $large = $offset >= $this->largeOffset;
        $extra = $large ? pack('vvP', 1, 8, $offset) : '';
        $this->write($this->directory, pack(
            'VvvvvVVVVvvvvvVV',
            0x02014B50, 45, 45, 0x0800, 0, $time, $crc, $size, $size,
            strlen($name), strlen($extra), 0, 0, 0, 0, $large ? self::MAX_32 : $offset,
        ).$name.$extra);
        $this->count++;
    }

    /**
     * @since 0.23.0
     *
     * @return array{zip: int, directory: int, count: int}
     */
    public function position(): array
    {
        if (! fflush($this->zip) || ! fflush($this->directory)) {
            throw new RuntimeException(self::WRITE_FAILED);
        }

        return ['zip' => (int) ftell($this->zip), 'directory' => (int) ftell($this->directory), 'count' => $this->count];
    }

    /**
     * Append the directory and close.
     *
     * @since 0.23.0
     */
    public function finish(): void
    {
        $start = (int) ftell($this->zip);
        $size = (int) ftell($this->directory);
        rewind($this->directory);

        while (! feof($this->directory)) {
            $this->write($this->zip, (string) fread($this->directory, self::CHUNK));
        }

        $end = (int) ftell($this->zip);
        $this->write($this->zip, pack('VPvvVVPPPP', 0x06064B50, 44, 45, 45, 0, 0, $this->count, $this->count, $size, $start));
        $this->write($this->zip, pack('VVPV', 0x07064B50, 0, $end, 1));
        $this->write($this->zip, pack(
            'VvvvvVVv',
            0x06054B50, 0, 0, min($this->count, 0xFFFF), min($this->count, 0xFFFF), min($size, self::MAX_32), min($start, self::MAX_32), 0,
        ));

        if (! fflush($this->zip)) {
            throw new RuntimeException(self::WRITE_FAILED);
        }

        $path = stream_get_meta_data($this->directory)['uri'];
        $this->close();
        @unlink($path);
    }

    /**
     * @since 0.23.0
     */
    public function close(): void
    {
        foreach ([$this->zip, $this->directory] as $handle) {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /**
     * @param  resource  $handle
     */
    protected function write($handle, string $bytes): void
    {
        if ($bytes !== '' && @fwrite($handle, $bytes) !== strlen($bytes)) {
            throw new RuntimeException(self::WRITE_FAILED);
        }
    }

    /**
     * @return resource
     */
    private function reopen(string $path, int $length)
    {
        $handle = @fopen($path, 'c+b');

        if ($handle === false || (fstat($handle)['size'] ?? 0) < $length || ! ftruncate($handle, $length)) {
            throw new RuntimeException('Docket could not carry on with the export. Start it again.');
        }

        fseek($handle, $length);

        return $handle;
    }

    private function dosTime(): int
    {
        $now = getdate();

        return ((max(1980, $now['year']) - 1980) << 25) | ($now['mon'] << 21) | ($now['mday'] << 16)
            | ($now['hours'] << 11) | ($now['minutes'] << 5) | ($now['seconds'] >> 1);
    }
}
