<?php

namespace App\Http\Controllers;

use App\Models\ReadingList;
use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * Turning public pages and feeds on and off.
 *
 * @since 0.22.0
 */
class SharingController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function store(ReadingList $list): RedirectResponse
    {
        if ($list->share_token === null) {
            $list->forceFill(['share_token' => Str::random(40)])->save();
        }

        return redirect()->route('lists.show', $list)->with('status', 'Anyone with the public link can now see this list\'s titles and links.');
    }

    /**
     * @since 0.22.0
     */
    public function destroy(ReadingList $list): RedirectResponse
    {
        $list->forceFill(['share_token' => null])->save();

        return redirect()->route('lists.show', $list)->with('status', 'The public link no longer works.');
    }

    /**
     * @since 0.22.0
     */
    public function storeListFeed(ReadingList $list): RedirectResponse
    {
        return $this->startFeed($list, route('lists.show', $list));
    }

    /**
     * @since 0.22.0
     */
    public function destroyListFeed(ReadingList $list): RedirectResponse
    {
        return $this->stopFeed($list, route('lists.show', $list));
    }

    /**
     * @since 0.22.0
     */
    public function storeTagFeed(Tag $tag): RedirectResponse
    {
        return $this->startFeed($tag, route('items.tagged', $tag));
    }

    /**
     * @since 0.22.0
     */
    public function destroyTagFeed(Tag $tag): RedirectResponse
    {
        return $this->stopFeed($tag, route('items.tagged', $tag));
    }

    private function startFeed(ReadingList|Tag $source, string $back): RedirectResponse
    {
        if ($source->feed_token === null) {
            $source->forceFill(['feed_token' => Str::random(40)])->save();
        }

        return redirect($back)->with('status', 'Anyone with the feed address can now read these titles and links.');
    }

    private function stopFeed(ReadingList|Tag $source, string $back): RedirectResponse
    {
        $source->forceFill(['feed_token' => null])->save();

        return redirect($back)->with('status', 'The feed address no longer works.');
    }
}
