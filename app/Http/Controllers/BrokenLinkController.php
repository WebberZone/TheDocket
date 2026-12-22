<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\LinkChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Saved pages that have stopped answering.
 *
 * @since 0.23.0
 */
class BrokenLinkController extends Controller
{
    /**
     * @since 0.23.0
     */
    public function index(): View
    {
        return view('broken-links.index', [
            'broken' => Item::query()->withoutBodies()->whereNotNull('link_broken_at')->latest('link_broken_at')->simplePaginate(50),
        ]);
    }

    /**
     * @since 0.23.0
     */
    public function recheck(Item $item, LinkChecker $checker): RedirectResponse
    {
        abort_if($item->hasNoPage(), 404);
        $checker->queue($item);

        return back()->with('status', 'The link will be checked again.');
    }
}
