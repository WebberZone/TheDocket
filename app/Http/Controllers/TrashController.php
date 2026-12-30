<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\Trash;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Deleted links: list them, put them back, or remove them for good.
 *
 * @since 0.22.0
 */
class TrashController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function index(Request $request, Trash $trash): View|RedirectResponse
    {
        // Also clears expired links on hosts with no scheduler.
        $trash->purgeExpired();

        $q = trim((string) $request->string('q')->limit(200, ''));
        $items = Item::onlyTrashed()
            ->withoutBodies()
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match->whereLike('title', "%{$q}%")->orWhereLike('url', "%{$q}%")))
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate(max(1, (int) settings('per_page')))
            ->withQueryString();

        if ($items->currentPage() > $items->lastPage()) {
            return redirect()->to($items->url($items->lastPage()));
        }

        return view('trash.index', ['items' => $items, 'q' => $q]);
    }

    /**
     * Put links back where they were. Also what Undo posts to.
     *
     * @since 0.22.0
     */
    public function restore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['integer'],
        ]);

        $count = 0;

        Item::onlyTrashed()
            ->withoutBodies()
            ->whereIn('items.id', $data['ids'])
            ->chunkById(100, function ($items) use (&$count): void {
                foreach ($items as $item) {
                    $item->restore();
                    $count++;
                }
            }, 'items.id', 'id');

        return back()->with('status', sprintf('Restored %d %s.', $count, $count === 1 ? 'item' : 'items'));
    }

    /**
     * Delete the ticked links for good.
     *
     * @since 0.28.0
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['integer'],
        ]);

        $count = 0;

        Item::onlyTrashed()
            ->withoutBodies()
            ->whereIn('items.id', $data['ids'])
            ->chunkById(100, function ($items) use (&$count): void {
                foreach ($items as $item) {
                    $item->forceDelete();
                    $count++;
                }
            }, 'items.id', 'id');

        return back()->with('status', trans_choice('Deleted :count link for good.|Deleted :count links for good.', $count));
    }

    /**
     * @since 0.22.0
     */
    public function destroy(int $item): RedirectResponse
    {
        Item::onlyTrashed()->withoutBodies()->findOrFail($item)->forceDelete();

        return back()->with('status', 'Deleted for good.');
    }

    /**
     * @since 0.22.0
     */
    public function empty(Trash $trash): RedirectResponse
    {
        $trash->empty();

        return back()->with('status', 'Trash emptied.');
    }
}
