<?php

namespace App\Http\Controllers;

use App\Exceptions\FetchFailedException;
use App\Exceptions\InvalidUrlException;
use App\Models\Feed;
use App\Services\Feeds\FeedException;
use App\Services\Feeds\FeedPoller;
use App\Services\Feeds\Opml;
use App\Services\UrlNormaliser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Feed subscriptions.
 *
 * @since 0.22.0
 */
class FeedController extends Controller
{
    /** Entries saved when a feed is added by hand. */
    public const BACKLOG = 5;

    public function __construct(private readonly UrlNormaliser $normaliser) {}

    /**
     * @since 0.22.0
     */
    public function index(): View
    {
        return view('feeds.index', ['feeds' => Feed::query()->orderBy('title')->orderBy('id')->get()]);
    }

    /**
     * Subscribe, checking the feed at once so a wrong address is refused.
     *
     * @since 0.22.0
     */
    public function store(Request $request, FeedPoller $poller): RedirectResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:2048']]);

        try {
            $url = $this->normaliser->clean($data['url']);
        } catch (InvalidUrlException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        if (Feed::query()->where('url', $url)->exists()) {
            throw ValidationException::withMessages(['url' => 'You already follow that feed.']);
        }

        if ($this->room() === 0) {
            throw ValidationException::withMessages(['url' => 'You follow as many feeds as Docket allows. Remove one first.']);
        }

        $feed = Feed::query()->create(['url' => $url, 'backlog' => self::BACKLOG]);

        try {
            $saved = $poller->poll($feed);
        } catch (FetchFailedException|FeedException $e) {
            $feed->delete();

            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        return redirect()->route('feeds.index')->with('status', "Following the feed. {$saved} ".($saved === 1 ? 'link' : 'links').' saved to your Inbox.');
    }

    /**
     * Stop following. Links already saved stay.
     *
     * @since 0.22.0
     */
    public function destroy(Feed $feed): RedirectResponse
    {
        $feed->delete();

        return redirect()->route('feeds.index')->with('status', 'Feed removed. The links it saved are still in your library.');
    }

    /**
     * Follow the feeds in an OPML file. None of their old entries are saved.
     *
     * @since 0.22.0
     */
    public function import(Request $request, Opml $opml): RedirectResponse
    {
        $request->validate(['opml' => ['required', 'file', 'max:1024']]);

        try {
            $listed = $opml->read((string) $request->file('opml')?->get());
        } catch (FeedException $e) {
            throw ValidationException::withMessages(['opml' => $e->getMessage()]);
        }

        $room = $this->room();
        $added = $skipped = 0;

        foreach ($listed as $entry) {
            try {
                $url = $this->normaliser->clean($entry['url']);
            } catch (InvalidUrlException) {
                $skipped++;

                continue;
            }

            if (strlen($url) > 2048 || $added >= $room || Feed::query()->where('url', $url)->exists()) {
                $skipped++;

                continue;
            }

            Feed::query()->create(['url' => $url, 'title' => $entry['title']]);
            $added++;
        }

        return redirect()->route('feeds.index')->with('status', "Added {$added} ".($added === 1 ? 'feed' : 'feeds').", skipped {$skipped}. New entries appear after the next check.");
    }

    /**
     * @since 0.22.0
     */
    public function export(Opml $opml): Response
    {
        return response($opml->write(), 200, [
            'Content-Type' => 'text/x-opml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="docket-feeds.opml"',
        ]);
    }

    private function room(): int
    {
        return max(0, (int) config('docket.feeds.max') - Feed::query()->count());
    }
}
