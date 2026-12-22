<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\LinkChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reading reminders and broken links.
 *
 * @since 0.22.0
 */
class FollowUpController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function index(): View
    {
        return view('follow-ups.index', [
            'reminders' => Item::query()->withoutBodies()->whereNotNull('remind_on')->orderBy('remind_on')->orderBy('id')->limit(200)->get(),
        ]);
    }

    /**
     * @since 0.23.0
     */
    public function broken(): View
    {
        return view('follow-ups.broken', [
            'broken' => Item::query()->withoutBodies()->whereNotNull('link_broken_at')->latest('link_broken_at')->simplePaginate(50),
        ]);
    }

    /**
     * @since 0.22.0
     */
    public function remind(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate(['remind_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']]);
        $item->forceFill(['remind_on' => $data['remind_on']])->save();

        return back()->with('status', 'Reminder set.');
    }

    /**
     * @since 0.22.0
     */
    public function clear(Item $item): RedirectResponse
    {
        $item->forceFill(['remind_on' => null])->save();

        return back()->with('status', 'Reminder removed.');
    }

    /**
     * @since 0.22.0
     */
    public function recheck(Item $item, LinkChecker $checker): RedirectResponse
    {
        abort_if($item->hasNoPage(), 404);
        $checker->queue($item);

        return back()->with('status', 'The link will be checked again.');
    }
}
