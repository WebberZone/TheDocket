<?php

namespace App\Services;

class ImageOptimizer
{
    public const MAX_PIXELS = 6_000_000;

    public function __construct(protected WebpEncoder $encoder) {}

    public function webp(string $bytes, string $mime, bool $manual = false): ?string
    {
        if ((! $manual && ! settings('images.convert_to_webp')) || ! $this->encoder->available() || $mime === 'image/gif' || $mime === 'image/webp') {
            return null;
        }

        if (! self::safeDimensions($bytes)) {
            return null;
        }

        $quality = max(40, min(95, (int) settings('images.webp_quality')));
        $encoded = $this->encoder->encode($bytes, $quality);

        if ($manual && ($encoded === null || @imagecreatefromstring($encoded) === false)) {
            throw new \RuntimeException('Unable to encode a readable WebP image.');
        }

        if ($encoded === null || strlen($encoded) >= strlen($bytes)) {
            return null;
        }

        return (new \finfo(FILEINFO_MIME_TYPE))->buffer($encoded) === 'image/webp' ? $encoded : null;
    }

    public static function safeDimensions(string $bytes): bool
    {
        $size = @getimagesizefromstring($bytes);

        return $size !== false
            && $size[0] > 0 && $size[0] <= 8000
            && $size[1] > 0 && $size[1] <= 8000
            && $size[0] <= intdiv(self::MAX_PIXELS, $size[1]);
    }
}
