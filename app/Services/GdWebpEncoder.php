<?php

namespace App\Services;

class GdWebpEncoder implements WebpEncoder
{
    public function available(): bool
    {
        return extension_loaded('gd')
            && function_exists('imagecreatefromstring')
            && function_exists('imagewebp')
            && function_exists('getimagesizefromstring');
    }

    public function encode(string $bytes, int $quality): ?string
    {
        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        return $this->encodeImage($image, $quality);
    }

    public function encodeImage(\GdImage $image, int $quality): ?string
    {
        if (! imageistruecolor($image) && ! imagepalettetotruecolor($image)) {
            return null;
        }

        ob_start();

        try {
            if (function_exists('imagealphablending') && function_exists('imagesavealpha')) {
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }

            if (! @imagewebp($image, null, max(40, min(95, $quality)))) {
                return null;
            }

            $encoded = ob_get_contents();

            return is_string($encoded) && $encoded !== '' ? $encoded : null;
        } finally {
            ob_end_clean();
        }
    }
}
