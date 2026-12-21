<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\ImageLocaliser;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves an article's locally stored images. They live on the private
 * disk, so only the logged-in owner can load them.
 */
class ItemImageController extends Controller
{
    public function __invoke(string $item, string $filename): StreamedResponse
    {
        return $this->serve($item, $filename, $filename, ImageLocaliser::mimeFor($filename));
    }

    public function thumbnail(string $item, string $filename): StreamedResponse
    {
        return $this->serve($item, 'thumbnails/'.$filename, $filename, 'image/webp');
    }

    protected function serve(string $itemId, string $relativePath, string $filename, string $mime): StreamedResponse
    {
        $item = Item::query()->select('id')->findOrFail($itemId);
        $path = $item->storageDirectory().'/'.$relativePath;
        $disk = Storage::disk(Item::disk());

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $filename, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
