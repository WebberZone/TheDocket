<?php

namespace App\Services;

use App\Models\Item;
use App\Support\MediaBudget;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ThumbnailService
{
    public function __construct(protected GdWebpEncoder $encoder) {}

    public function pathFor(Item $item, string $filename): string
    {
        return $item->storageDirectory().'/thumbnails/'.$filename.'.webp';
    }

    public function url(Item $item, string $filename): string
    {
        return $this->previewUrl($item->id, $filename, Storage::disk(Item::disk())->exists($this->pathFor($item, $filename)));
    }

    /**
     * The picture a list shows for a link: its screenshot or lead image, or a placeholder.
     *
     * @since 0.23.0
     */
    public function preview(Item $item): string
    {
        $path = $item->screenshot_path ?: $item->lead_image_path;

        return $path ? $this->url($item, $path) : asset('images/preview-placeholder.svg');
    }

    public function previewUrl(int $itemId, string $filename, bool $hasThumbnail): string
    {
        return $hasThumbnail
            ? route('items.thumbnail', [$itemId, $filename.'.webp'], false)
            : route('items.image', [$itemId, $filename], false);
    }

    /**
     * Make the thumbnail for a stored image, if the media limit has room.
     *
     * @param  ?MediaBudget  $budget  The job's room for media; one is made when null.
     */
    public function generate(Item $item, string $filename, ?MediaBudget $budget = null): ?string
    {
        $disk = Storage::disk(Item::disk());
        $sourcePath = $item->storageDirectory().'/'.$filename;

        if (! $this->encoder->available() || ! preg_match('/^'.ImageLocaliser::FILENAME_PATTERN.'$/', $filename)) {
            return null;
        }

        try {
            $path = $this->pathFor($item, $filename);
            if ($disk->exists($path) || ! $disk->exists($sourcePath)) {
                return null;
            }

            $bytes = $disk->get($sourcePath);
            if ($bytes === null || ! ImageOptimizer::safeDimensions($bytes)) {
                return null;
            }

            $source = @imagecreatefromstring($bytes);
            if ($source === false) {
                return null;
            }

            $width = imagesx($source);
            $height = imagesy($source);
            $target = imagecreatetruecolor(224, 160);

            if (function_exists('imagealphablending') && function_exists('imagesavealpha')) {
                imagealphablending($target, false);
                imagesavealpha($target, true);
                $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
                imagefill($target, 0, 0, $transparent);
            }

            if ($filename === $item->screenshot_path) {
                // A screenshot fills the frame from the top, where its heading is.
                $scale = max(224 / $width, 160 / $height);
                $cropWidth = min($width, (int) round(224 / $scale));
                $cropHeight = min($height, (int) round(160 / $scale));

                imagecopyresampled($target, $source, 0, 0, (int) floor(($width - $cropWidth) / 2), 0, 224, 160, $cropWidth, $cropHeight);
            } else {
                // Any other picture is shown whole: cropping cuts the words off wide ones.
                $scale = min(224 / $width, 160 / $height);
                $fitWidth = max(1, (int) round($width * $scale));
                $fitHeight = max(1, (int) round($height * $scale));

                imagecopyresampled($target, $source, intdiv(224 - $fitWidth, 2), intdiv(160 - $fitHeight, 2), 0, 0, $fitWidth, $fitHeight, $width, $height);
            }

            $thumbnail = $this->encoder->encodeImage($target, (int) settings('images.webp_quality'));
            if ($thumbnail === null || strlen($thumbnail) >= strlen($bytes) || (new \finfo(FILEINFO_MIME_TYPE))->buffer($thumbnail) !== 'image/webp') {
                return null;
            }

            $budget ??= app(Usage::class)->mediaBudget($item);

            if (! $budget->fits(strlen($thumbnail)) || ! $disk->put($path, $thumbnail)) {
                return null;
            }

            $budget->spend(strlen($thumbnail));

            return 'thumbnails/'.$filename.'.webp';
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public function delete(Item $item, ?string $filename): void
    {
        if (is_string($filename) && preg_match('/^'.ImageLocaliser::FILENAME_PATTERN.'$/', $filename)) {
            Storage::disk(Item::disk())->delete($this->pathFor($item, $filename));
        }
    }
}
