<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ReadingList;
use Illuminate\Http\Response;

/**
 * A shared list as anyone with its link sees it: titles and original links,
 * never the stored copies.
 *
 * @since 0.22.0
 */
class PublicListController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function __invoke(string $token): Response
    {
        $list = ReadingList::query()->where('share_token', $token)->firstOrFail();

        // Only what the page prints is loaded; paginating the relation would add items.*.
        $items = Item::query()->linked()
            ->whereHas('readingLists', fn ($query) => $query->whereKey($list->id))
            ->select(['items.id', 'items.url', 'items.resolved_url', 'items.title'])
            ->orderByDesc('items.added_at')->orderByDesc('items.id')
            ->simplePaginate(100);

        return response()->view('public.list', ['list' => $list, 'items' => $items], 200, [
            'X-Robots-Tag' => 'noindex, nofollow',
            // Turning sharing off takes effect at once.
            'Cache-Control' => 'private, no-store',
        ])->withHeaders(['Referrer-Policy' => 'no-referrer']);
    }
}
