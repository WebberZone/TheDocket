<?php

namespace App\Support;

/**
 * How large an uploaded file may be: what PHP allows, and a cap where one applies.
 *
 * @since 0.23.0
 */
class Uploads
{
    /**
     * The smaller of upload_max_filesize and post_max_size in kilobytes, or
     * null when PHP sets no limit (0 or less).
     *
     * @since 0.23.0
     */
    public static function phpLimitKb(?string $upload = null, ?string $post = null): ?int
    {
        $limits = array_filter([
            self::bytes($upload ?? (string) ini_get('upload_max_filesize')),
            self::bytes($post ?? (string) ini_get('post_max_size')),
        ], fn (int $bytes): bool => $bytes > 0);

        return $limits === [] ? null : intdiv(min($limits), 1024);
    }

    /**
     * The limit to show and enforce: the stricter of the cap and PHP's.
     *
     * @since 0.23.0
     */
    public static function limitKb(?int $capKb = null): ?int
    {
        $limits = array_filter([$capKb, self::phpLimitKb()], fn (?int $limit): bool => $limit !== null);

        return $limits === [] ? null : min($limits);
    }

    /**
     * Restores and exports carrying article text: only PHP limits them on a
     * self-hosted install.
     *
     * @since 0.23.0
     */
    public static function largeImportKb(): ?int
    {
        return self::limitKb(config('docket.hosted') ? (int) config('docket.import.max_large_kb') : null);
    }

    /**
     * A size in kilobytes as "20 MB", or "512 KB" below a megabyte.
     *
     * @since 0.23.0
     */
    public static function format(int $kilobytes): string
    {
        return $kilobytes < 1024 ? $kilobytes.' KB' : rtrim(rtrim(number_format($kilobytes / 1024, 1, '.', ''), '0'), '.').' MB';
    }

    /**
     * An ini size such as "8M" in bytes.
     */
    private static function bytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
