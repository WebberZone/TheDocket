<?php

namespace App\Services\Import;

use App\Support\DisplayDate;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * The CSV every converted upload becomes: Pocket's columns, which the
 * importer already reads, plus the state Pocket had no columns for.
 *
 * @since 0.22.0
 */
class ImportRows
{
    public const COLUMNS = [
        'url', 'title', 'time_added', 'tags', 'status',
        'docket_format', 'docket_favourite', 'docket_lists', 'docket_progress',
        'docket_archived_at', 'docket_favourited_at', 'docket_last_read_at', 'docket_highlights', 'docket_email', 'docket_note',
    ];

    private const WRITE_FAILED = ':app could not prepare the upload: the server may be out of disk space.';

    /** @var resource */
    private $handle;

    private int $count = 0;

    /**
     * @since 0.22.0
     */
    public function __construct(string $path)
    {
        $directory = dirname($path);

        if (! is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }

        $handle = @fopen($path, 'wb');

        if ($handle === false) {
            throw new RuntimeException(__(self::WRITE_FAILED));
        }

        $this->handle = $handle;
        $this->write(self::COLUMNS);
    }

    /**
     * Add one link. Dates may be Unix times or anything strtotime() reads.
     *
     * @since 0.22.0
     *
     * @param  array{url?: mixed, title?: mixed, added_at?: mixed, tags?: list<string>, archived?: bool, favourite?: bool, lists?: list<string>, progress?: mixed, archived_at?: mixed, favourited_at?: mixed, last_read_at?: mixed, highlights?: list<array<array-key, mixed>>, email?: array{html: string, site_name: string}|null, note?: mixed}  $link
     */
    public function add(array $link): void
    {
        $url = $this->text($link['url'] ?? '');

        if ($url === '') {
            return;
        }

        $tags = array_map(fn (string $tag): string => str_replace('|', ' ', $tag), $link['tags'] ?? []);
        $progress = $link['progress'] ?? null;

        $this->write([
            $url,
            $this->text($link['title'] ?? ''),
            self::timestamp($link['added_at'] ?? null),
            implode('|', $tags),
            ($link['archived'] ?? false) ? 'archive' : 'unread',
            '1',
            ($link['favourite'] ?? false) ? '1' : '',
            ($link['lists'] ?? []) === [] ? '' : (string) json_encode($link['lists'], JSON_INVALID_UTF8_SUBSTITUTE),
            is_numeric($progress) ? (string) max(0, min(1, (float) $progress)) : '',
            self::timestamp($link['archived_at'] ?? null),
            self::timestamp($link['favourited_at'] ?? null),
            self::timestamp($link['last_read_at'] ?? null),
            ($link['highlights'] ?? []) === [] ? '' : (string) json_encode($link['highlights'], JSON_INVALID_UTF8_SUBSTITUTE),
            ($link['email'] ?? null) === null ? '' : (string) json_encode($link['email'], JSON_INVALID_UTF8_SUBSTITUTE),
            $this->text($link['note'] ?? ''),
        ]);

        $this->count++;
    }

    /**
     * Finish the file.
     *
     * @since 0.22.0
     *
     * @return int the links written
     */
    public function close(): int
    {
        if (is_resource($this->handle) && ! fclose($this->handle)) {
            throw new RuntimeException(__(self::WRITE_FAILED));
        }

        return $this->count;
    }

    /**
     * A Unix time as text, or nothing when the value is not a date.
     *
     * @since 0.22.0
     */
    public static function timestamp(mixed $value): string
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            $seconds = (float) $value;

            if (! is_finite($seconds)) {
                return '';
            }

            // Milliseconds or microseconds.
            while ($seconds > 100_000_000_000) {
                $seconds /= 1000;
            }

            return $seconds > 0 ? (string) (int) $seconds : '';
        }

        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        try {
            // A date written without a zone is the owner's local time.
            $seconds = Carbon::parse($value, DisplayDate::zone())->getTimestamp();
        } catch (Throwable) {
            return '';
        }

        return $seconds > 0 ? (string) $seconds : '';
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @param  list<string>  $fields
     */
    private function write(array $fields): void
    {
        if (fputcsv($this->handle, $fields, ',', '"', '') === false) {
            throw new RuntimeException(__(self::WRITE_FAILED));
        }
    }
}
