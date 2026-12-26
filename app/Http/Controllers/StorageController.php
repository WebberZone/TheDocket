<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\PageCopies\PageCopies;
use App\Services\Usage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\Paginator;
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
        return view('storage.index', [
            'used' => Usage::measure(DB::connection()),
            'limit' => $usage->limits()->mediaBytes,
            'largest' => $this->largest(),
        ]);
    }

    /**
     * Rank ids from the size index alone, then load one page of links, so no
     * article text is read for the others.
     *
     * @return Paginator<int, Item>
     */
    private function largest(): Paginator
    {
        $images = DB::table('media_images')->select('item_id')->selectRaw('sum(bytes) as image_bytes')->groupBy('item_id');
        $size = 'coalesce(image_bytes, 0) + page_copy_bytes + pdf_bytes';

        $ranked = DB::query()
            ->fromRaw('items indexed by items_page_copy_bytes_pdf_bytes_index')
            ->leftJoinSub($images, 'images', 'images.item_id', '=', 'items.id')
            ->select('items.id')
            ->selectRaw('coalesce(image_bytes, 0) as image_bytes')
            ->selectRaw("$size as total_bytes")
            ->whereRaw("$size > 0")
            ->whereNotIn('items.id', Item::onlyTrashed()->select('id'))
            ->orderByDesc('total_bytes')
            ->orderByDesc('items.id')
            ->simplePaginate(25);
        assert($ranked instanceof Paginator);

        $items = Item::query()->withoutBodies()->findMany($ranked->pluck('id'))->keyBy('id');

        return $ranked->through(fn (object $row): Item => $items[$row->id]->forceFill(['image_bytes' => $row->image_bytes, 'total_bytes' => $row->total_bytes]));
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
