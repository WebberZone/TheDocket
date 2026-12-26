<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\PageCopies\PageCopies;
use App\Services\Usage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * What takes up space, and ways to free some.
 *
 * @since 0.24.0
 */
class StorageController extends Controller
{
    /**
     * @since 0.24.0
     */
    public function index(Usage $usage): View
    {
        $images = DB::table('media_images')->select('item_id')->selectRaw('sum(bytes) as image_bytes')->groupBy('item_id');
        $size = 'coalesce(image_bytes, 0) + page_copy_bytes + pdf_bytes';

        return view('storage.index', [
            'used' => Usage::measure(DB::connection()),
            'limit' => $usage->limits()->mediaBytes,
            'largest' => Item::query()
                ->withoutBodies()
                ->addSelect(['image_bytes', 'page_copy_bytes', 'pdf_bytes'])
                ->selectRaw("$size as total_bytes")
                ->leftJoinSub($images, 'images', 'images.item_id', '=', 'items.id')
                ->whereRaw("$size > 0")
                ->orderByDesc('total_bytes')
                ->orderByDesc('items.id')
                ->simplePaginate(25),
        ]);
    }

    /**
     * Delete every page copy, those of links in the Trash included.
     *
     * @since 0.24.0
     */
    public function destroyPageCopies(PageCopies $copies): RedirectResponse
    {
        $count = $copies->deleteAll();

        return redirect()->route('storage.index')->with('status', trans_choice(':count page copy deleted.|:count page copies deleted.', $count));
    }
}
