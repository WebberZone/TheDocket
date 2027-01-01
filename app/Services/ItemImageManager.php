<?php

namespace App\Services;

use App\Enums\FetchStatus;
use App\Models\Item;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Masterminds\HTML5;
use Throwable;

class ItemImageManager
{
    public function __construct(private ThumbnailService $thumbnails, private MediaIndex $index) {}

    public static function roles(object $image): array
    {
        $roles = [];
        if ($image->is_featured) {
            $roles[] = __('Featured image');
        }
        if ($image->is_screenshot) {
            $roles[] = __('Screenshot');
        }
        if ($image->is_inline) {
            $roles[] = __('Inline image');
        }

        return $roles ?: [__('Unused image')];
    }

    public function listing(Item $item): array
    {
        $images = DB::table('media_images')->where('item_id', $item->id)->orderBy('filename')->get();
        $rows = [];

        foreach ($images as $image) {
            $rows[] = [
                'id' => $image->id,
                'filename' => $image->filename,
                'preview' => $this->thumbnails->previewUrl($item->id, $image->filename, $image->thumbnail_bytes > 0),
                'size' => $image->bytes,
                'thumbnail_size' => $image->thumbnail_bytes,
                'roles' => self::roles($image),
            ];
        }

        return ['images' => $rows, 'totalBytes' => array_sum(array_column($rows, 'size'))];
    }

    public function remove(Item $item, ?string $filename): bool
    {
        $query = DB::table('media_images')->where('item_id', $item->id);
        if ($filename !== null) {
            $query->where('filename', $filename);
        }

        $names = $query->pluck('filename')->all();
        abort_if($filename !== null && ! $names, 404);

        return $this->removeFiles($item, $names);
    }

    public function removeMediaIds(array $ids): bool
    {
        $selected = DB::table('media_images')->whereIn('id', $ids)->get(['item_id', 'filename']);
        abort_unless($selected->count() === count($ids), 404);

        $success = true;
        foreach ($selected->groupBy('item_id') as $itemId => $images) {
            $item = Item::query()->findOrFail($itemId, [
                'id', 'content_html', 'lead_image_path', 'lead_image_url',
                'screenshot_path', 'screenshot_status', 'screenshot_at',
            ]);
            if (! $this->removeFiles($item, $images->pluck('filename')->all())) {
                $success = false;
            }
        }

        return $success;
    }

    /**
     * Remove every image the Media library shows, stopping after a while so the
     * request cannot time out. Articles still being fetched are left alone.
     *
     * @since 0.29.0
     *
     * @return array{removed: int, remaining: int}
     */
    public function removeAll(int $seconds = 20): array
    {
        $deadline = microtime(true) + $seconds;
        $removed = 0;
        $items = Item::query()->select('id')
            ->whereIn('id', DB::table('media_images')->select('item_id'))
            ->where('fetch_status', '!=', FetchStatus::Pending->value);

        foreach ($items->lazyById(100) as $item) {
            // A refresh may have started since this batch was read.
            if (! Item::query()->whereKey($item->id)->where('fetch_status', '!=', FetchStatus::Pending->value)->exists()) {
                continue;
            }

            $count = DB::table('media_images')->where('item_id', $item->id)->count();

            try {
                $removed += $this->remove($item, null) ? $count : 0;
            } catch (Throwable $exception) {
                report($exception);
            }

            if (microtime(true) >= $deadline) {
                break;
            }
        }

        $remaining = DB::table('media_images')
            ->whereNotIn('item_id', DB::table('items')->whereNotNull('deleted_at')->select('id'))
            ->count();

        return ['removed' => $removed, 'remaining' => $remaining];
    }

    private function removeFiles(Item $item, array $names): bool
    {
        if (! $names) {
            return true;
        }

        $paths = [];
        foreach ($names as $name) {
            abort_unless(preg_match('/^'.ImageLocaliser::FILENAME_PATTERN.'$/D', $name), 404);
            $paths[] = $this->thumbnails->pathFor($item, $name);
            $paths[] = $item->storageDirectory().'/'.$name;
        }

        // Read again under the write lock, so a fetch that just finished is not overwritten.
        DB::transaction(function () use ($item, $names): void {
            $item->refresh();

            if (in_array($item->lead_image_path, $names, true)) {
                $item->lead_image_path = null;
                $item->lead_image_url = null;
            }
            if (in_array($item->screenshot_path, $names, true)) {
                $item->screenshot_path = null;
                $item->screenshot_status = null;
                $item->screenshot_at = null;
            }

            $this->removeInlineImages($item, $names);
            if ($item->isDirty()) {
                $item->saveOrFail();
            }
        });

        if (! Storage::disk(Item::disk())->delete($paths)) {
            $this->index->syncItem($item);

            return false;
        }

        DB::table('media_images')->where('item_id', $item->id)->whereIn('filename', $names)->delete();

        return true;
    }

    private function removeInlineImages(Item $item, array $filenames): void
    {
        $html = (string) $item->content_html;
        if (! str_contains($html, '<img')) {
            return;
        }

        $parser = new HTML5(['disable_html_ns' => true]);
        $fragment = $parser->loadHTMLFragment($html);
        $root = $fragment->ownerDocument->createElement('div');
        $root->appendChild($fragment);
        $srcs = array_fill_keys(array_map(
            fn (string $filename): string => route('items.image', [$item, $filename], false),
            $filenames
        ), true);
        $changed = false;
        foreach (iterator_to_array($root->getElementsByTagName('img')) as $image) {
            if (isset($srcs[$image->getAttribute('src')])) {
                $parent = $image->parentNode;
                $parent->removeChild($image);
                while ($parent instanceof \DOMElement && $parent !== $root) {
                    if ($parent->getElementsByTagName('img')->length > 0 || $parent->getElementsByTagName('svg')->length > 0) {
                        break;
                    }
                    $next = $parent->parentNode;
                    if (trim($parent->textContent) === '' && in_array($parent->tagName, ['a', 'span', 'picture', 'p', 'figure'], true)) {
                        $next->removeChild($parent);
                    }
                    $parent = $next;
                }
                $changed = true;
            }
        }

        if ($changed) {
            $item->content_html = $parser->saveHTML($root->childNodes);
            $item->content_text = HtmlSanitiser::toText($item->content_html);
            $item->word_count = HtmlSanitiser::wordCount($item->content_text);
            $item->reading_time = (int) ceil($item->word_count / max(1, (int) settings('words_per_minute')));
        }
    }
}
