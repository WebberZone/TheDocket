<?php

namespace App\Services;

use App\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MediaIndex
{
    public function syncItem(Item $item): int
    {
        $disk = Storage::disk(Item::disk());
        $directory = $item->storageDirectory();
        $images = [];

        foreach ($disk->allFiles($directory) as $path) {
            $parent = dirname($path);
            $filename = basename($path);
            $isThumbnail = $parent === $directory.'/thumbnails' && str_ends_with($filename, '.webp');

            if ($isThumbnail) {
                $filename = substr($filename, 0, -5);
            } elseif ($parent !== $directory) {
                continue;
            }

            if (! preg_match('/^'.ImageLocaliser::FILENAME_PATTERN.'$/D', $filename)) {
                continue;
            }

            $images[$filename] ??= ['original_bytes' => 0, 'thumbnail_bytes' => 0, 'saved_at' => 0];
            $size = $disk->size($path);
            $modified = $disk->lastModified($path);

            if ($isThumbnail) {
                $images[$filename]['thumbnail_bytes'] = $size;
                if ($images[$filename]['saved_at'] === 0) {
                    $images[$filename]['saved_at'] = $modified;
                }
            } else {
                $images[$filename]['original_bytes'] = $size;
                $images[$filename]['saved_at'] = $modified;
            }
        }

        preg_match_all('#src="/items/'.$item->id.'/images/('.ImageLocaliser::FILENAME_PATTERN.')/view"#', (string) $item->content_html, $matches);
        $inline = array_fill_keys($matches[1], true);
        $now = now();
        $rows = [];

        foreach ($images as $filename => $image) {
            $rows[] = [
                'item_id' => $item->id,
                'filename' => $filename,
                'bytes' => $image['original_bytes'] + $image['thumbnail_bytes'],
                'thumbnail_bytes' => $image['thumbnail_bytes'],
                'is_featured' => $item->lead_image_path === $filename,
                'is_inline' => isset($inline[$filename]),
                'is_screenshot' => $item->screenshot_path === $filename,
                'saved_at' => $image['saved_at'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($item, $images, $rows): void {
            if ($rows !== []) {
                DB::table('media_images')->upsert(
                    $rows,
                    ['item_id', 'filename'],
                    ['bytes', 'thumbnail_bytes', 'is_featured', 'is_inline', 'is_screenshot', 'saved_at', 'updated_at']
                );
            }

            $stale = DB::table('media_images')->where('item_id', $item->id);
            if ($images !== []) {
                $stale->whereNotIn('filename', array_keys($images));
            }
            $stale->delete();
        });

        return count($rows);
    }

    public function rebuild(int $chunkSize = 100): int
    {
        $ids = DB::table('media_images')->distinct()->pluck('item_id')->all();

        foreach (Storage::disk(Item::disk())->directories('items') as $directory) {
            if (preg_match('#^items/(\d+)$#D', $directory, $matches)) {
                $ids[] = (int) $matches[1];
            }
        }

        $ids = array_unique($ids);
        sort($ids, SORT_NUMERIC);
        $indexed = 0;

        foreach (array_chunk($ids, max(1, $chunkSize)) as $batch) {
            // Trashed links keep their images, and an older database has no Trash yet.
            foreach (Item::withTrashed()
                ->select(['id', 'content_html', 'lead_image_path', 'screenshot_path'])
                ->whereIn('id', $batch)
                ->orderBy('id')
                ->get() as $item) {
                $indexed += $this->syncItem($item);
            }
        }

        return $indexed;
    }
}
