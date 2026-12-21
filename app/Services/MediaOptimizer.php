<?php

namespace App\Services;

use App\Models\Item;
use App\Support\MediaBudget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaOptimizer
{
    public function __construct(
        private ImageOptimizer $optimizer,
        private ThumbnailService $thumbnails,
    ) {}

    /**
     * @return array{status: string, saved: int}
     */
    public function optimise(int $mediaId): array
    {
        $media = DB::table('media_images')->where('id', $mediaId)->first();
        if ($media === null) {
            return $this->skipped();
        }

        $filename = (string) $media->filename;
        if (! preg_match('/^'.ImageLocaliser::FILENAME_PATTERN.'$/D', $filename)
            || ! preg_match('/\.(?:jpg|png)$/D', $filename)
            || $media->is_screenshot) {
            return $this->skipped();
        }

        $item = Item::query()->find($media->item_id, [
            'id', 'content_html', 'lead_image_path', 'screenshot_path',
        ]);
        if ($item === null || $item->screenshot_path === $filename) {
            return $this->skipped();
        }

        $disk = Storage::disk(Item::disk());
        $sourcePath = $item->storageDirectory().'/'.$filename;
        if (! $disk->exists($sourcePath)) {
            return $this->skipped();
        }

        $newPath = null;
        $thumbnailPath = null;
        $createdNewFile = false;
        $createdNewThumbnail = false;
        $switchCompleted = false;

        try {
            $bytes = $disk->get($sourcePath);
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            if (! in_array($mime, ['image/jpeg', 'image/png'], true)
                || ($mime === 'image/jpeg' && ! str_ends_with($filename, '.jpg'))
                || ($mime === 'image/png' && ! str_ends_with($filename, '.png'))
                || ($mime === 'image/png' && $this->isAnimatedPng($bytes))
                || ! ImageOptimizer::safeDimensions($bytes)) {
                return $this->skipped();
            }

            $sourceUrl = route('items.image', [$item->id, $filename], false);
            $newHtml = $this->replaceImageSources((string) $item->content_html, $sourceUrl, '');
            $isInline = $newHtml !== (string) $item->content_html;
            $isFeatured = $item->lead_image_path === $filename;
            if (! $isInline && ! $isFeatured) {
                return $this->skipped();
            }

            $webp = $this->optimizer->webp($bytes, $mime, true);
            if ($webp === null || (new \finfo(FILEINFO_MIME_TYPE))->buffer($webp) !== 'image/webp') {
                return $this->skipped();
            }

            $newFilename = hash('sha256', $webp).'.webp';
            $newPath = $item->storageDirectory().'/'.$newFilename;
            $thumbnailPath = $this->thumbnails->pathFor($item, $newFilename);
            $oldThumbnailPath = $this->thumbnails->pathFor($item, $filename);
            $destinationExisted = $disk->exists($newPath);
            if (! $destinationExisted && ! $disk->put($newPath, $webp)) {
                return ['status' => 'failed', 'saved' => 0];
            }
            $createdNewFile = ! $destinationExisted;
            if ($disk->get($newPath) !== $webp) {
                throw new \RuntimeException('Stored WebP verification failed.');
            }

            $newThumbnailExisted = $disk->exists($thumbnailPath);
            $oldThumbnailExisted = $disk->exists($oldThumbnailPath);
            if (! $newThumbnailExisted && ($isFeatured || $oldThumbnailExisted)) {
                // The net-saving check below guarantees the conversion shrinks usage, so it is never refused.
                $this->thumbnails->generate($item, $newFilename, new MediaBudget(null, fn (): int => 0));
                $createdNewThumbnail = $disk->exists($thumbnailPath);
            }

            $oldThumbnailBytes = $disk->exists($oldThumbnailPath) ? $disk->size($oldThumbnailPath) : 0;
            $newThumbnailBytes = $disk->exists($thumbnailPath) ? $disk->size($thumbnailPath) : 0;
            $additionalTargetBytes = $destinationExisted ? 0 : strlen($webp);
            $additionalThumbnailBytes = $newThumbnailExisted ? 0 : $newThumbnailBytes;
            if (strlen($bytes) + $oldThumbnailBytes <= $additionalTargetBytes + $additionalThumbnailBytes) {
                $this->removeNewFiles($disk, $newPath, $thumbnailPath, ! $destinationExisted, ! $newThumbnailExisted);

                return $this->skipped();
            }

            $switchResult = DB::transaction(function () use ($item, $filename, $newFilename, $sourceUrl, $mediaId, $disk, $newPath, $thumbnailPath, $media): array {
                $current = Item::query()->lockForUpdate()->find($item->id, [
                    'id', 'content_html', 'lead_image_path', 'screenshot_path',
                ]);
                if ($current === null || $current->screenshot_path === $filename) {
                    return ['switched' => false, 'still_referenced' => false];
                }

                $currentHtml = (string) $current->content_html;
                $nextHtml = $this->replaceImageSources(
                    $currentHtml,
                    $sourceUrl,
                    route('items.image', [$current->id, $newFilename], false)
                );
                $inline = $nextHtml !== $currentHtml;
                $featured = $current->lead_image_path === $filename;
                if (! $inline && ! $featured) {
                    return ['switched' => false, 'still_referenced' => false];
                }

                $updates = [];
                if ($inline) {
                    $updates['content_html'] = $nextHtml;
                }
                if ($featured) {
                    $updates['lead_image_path'] = $newFilename;
                }

                $query = Item::query()->whereKey($current->id)
                    ->where('content_html', $current->content_html)
                    ->where('lead_image_path', $current->lead_image_path)
                    ->where('screenshot_path', $current->screenshot_path);
                if ($query->update($updates) !== 1) {
                    return ['switched' => false, 'still_referenced' => false];
                }

                $inline = $this->hasImageSource($nextHtml, route('items.image', [$current->id, $newFilename], false));
                $featured = ($updates['lead_image_path'] ?? $current->lead_image_path) === $newFilename;
                $screenshot = $current->screenshot_path === $newFilename;
                $target = DB::table('media_images')->where('item_id', $current->id)
                    ->where('filename', $newFilename)->first();
                $now = now();
                $thumbnailBytes = $disk->exists($thumbnailPath) ? $disk->size($thumbnailPath) : 0;
                $newBytes = $disk->size($newPath) + $thumbnailBytes;
                $roles = [
                    'bytes' => $newBytes,
                    'thumbnail_bytes' => $thumbnailBytes,
                    'is_featured' => $featured || ($target->is_featured ?? false),
                    'is_inline' => $inline || ($target->is_inline ?? false),
                    'is_screenshot' => $screenshot || ($target->is_screenshot ?? false),
                    'saved_at' => $now->timestamp,
                    'updated_at' => $now,
                ];
                $stillReferenced = ($updates['lead_image_path'] ?? $current->lead_image_path) === $filename
                    || $current->screenshot_path === $filename
                    || str_contains($nextHtml, $filename);
                if ($target === null) {
                    DB::table('media_images')->where('id', $mediaId)->update([
                        'filename' => $newFilename,
                        ...$roles,
                    ]);
                    if ($stillReferenced) {
                        DB::table('media_images')->insert([
                            'item_id' => $current->id,
                            'filename' => $filename,
                            'bytes' => $media->bytes,
                            'thumbnail_bytes' => $media->thumbnail_bytes,
                            'is_featured' => false,
                            'is_inline' => false,
                            'is_screenshot' => false,
                            'saved_at' => $media->saved_at,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                } else {
                    DB::table('media_images')->where('id', $target->id)->update($roles);
                    if (! $stillReferenced) {
                        DB::table('media_images')->where('id', $mediaId)->update([
                            'is_featured' => false,
                            'is_inline' => false,
                            'is_screenshot' => false,
                            'updated_at' => $now,
                        ]);
                    }
                }

                return ['switched' => true, 'still_referenced' => $stillReferenced];
            });
            $switched = $switchResult['switched'];
            $switchCompleted = $switched;

            if (! $switched) {
                $this->removeNewFiles($disk, $newPath, $thumbnailPath, ! $destinationExisted, ! $newThumbnailExisted);

                return $this->skipped();
            }

            $after = $this->finishConversion($disk, $media, $switchResult['still_referenced'], $sourcePath, $oldThumbnailPath, $newPath, $thumbnailPath);
            $before = strlen($bytes) + $oldThumbnailBytes
                + ($destinationExisted ? strlen($webp) : 0)
                + ($newThumbnailExisted ? $newThumbnailBytes : 0);

            return ['status' => 'converted', 'saved' => max(0, $before - $after)];
        } catch (Throwable $exception) {
            if (! $switchCompleted && is_string($newPath) && is_string($thumbnailPath)) {
                $this->removeNewFiles($disk, $newPath, $thumbnailPath, $createdNewFile, $createdNewThumbnail);
            }
            report($exception);

            return ['status' => 'failed', 'saved' => 0];
        }
    }

    private function finishConversion(object $disk, object $media, bool $stillReferenced, string $sourcePath, string $oldThumbnailPath, string $newPath, string $thumbnailPath): int
    {
        if (! $stillReferenced) {
            $disk->delete([$sourcePath, $oldThumbnailPath]);
            if (! $disk->exists($sourcePath) && ! $disk->exists($oldThumbnailPath)) {
                DB::table('media_images')->where('item_id', $media->item_id)->where('filename', $media->filename)->delete();
            } elseif (DB::table('media_images')->where('item_id', $media->item_id)->where('filename', $media->filename)->doesntExist()) {
                DB::table('media_images')->insert([
                    'item_id' => $media->item_id,
                    'filename' => $media->filename,
                    'bytes' => $media->bytes,
                    'thumbnail_bytes' => $media->thumbnail_bytes,
                    'is_featured' => false,
                    'is_inline' => false,
                    'is_screenshot' => false,
                    'saved_at' => $media->saved_at,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return ($disk->exists($sourcePath) ? $disk->size($sourcePath) : 0)
            + ($disk->exists($oldThumbnailPath) ? $disk->size($oldThumbnailPath) : 0)
            + ($disk->exists($newPath) ? $disk->size($newPath) : 0)
            + ($disk->exists($thumbnailPath) ? $disk->size($thumbnailPath) : 0);
    }

    private function replaceImageSources(string $html, string $source, string $replacement): string
    {
        $pattern = '/(\bsrc\s*=\s*)(["\'])'.preg_quote($source, '/').'\\2/i';

        return preg_replace_callback($pattern, fn (array $match): string => $match[1].$match[2].$replacement.$match[2], $html) ?? $html;
    }

    private function hasImageSource(string $html, string $source): bool
    {
        return preg_match('/\bsrc\s*=\s*(["\'])'.preg_quote($source, '/').'\\1/i', $html) === 1;
    }

    private function isAnimatedPng(string $bytes): bool
    {
        if (! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return false;
        }

        $offset = 8;
        $length = strlen($bytes);
        while ($offset + 12 <= $length) {
            $chunkLength = unpack('Nlength', substr($bytes, $offset, 4))['length'];
            $type = substr($bytes, $offset + 4, 4);
            if ($type === 'acTL') {
                return true;
            }
            if ($chunkLength > $length - $offset - 12) {
                return false;
            }
            $offset += $chunkLength + 12;
            if ($type === 'IEND') {
                break;
            }
        }

        return false;
    }

    private function removeNewFiles(object $disk, string $newPath, string $thumbnailPath, bool $newFile, bool $newThumbnail): void
    {
        $paths = [];
        if ($newFile) {
            $paths[] = $newPath;
        }
        if ($newThumbnail) {
            $paths[] = $thumbnailPath;
        }
        if ($paths !== []) {
            $disk->delete($paths);
        }
    }

    /** @return array{status: string, saved: int} */
    private function skipped(): array
    {
        return ['status' => 'skipped', 'saved' => 0];
    }
}
