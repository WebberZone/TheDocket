<?php

namespace App\Http\Controllers;

use App\Exceptions\FetchFailedException;
use App\Exceptions\InvalidUrlException;
use App\Models\Feed;
use App\Services\Feeds\FeedException;
use App\Services\Feeds\FeedLimits;
use App\Services\Feeds\FeedPoller;
use App\Services\Feeds\Opml;
use App\Services\UrlNormaliser;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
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
    public function __construct(private readonly UrlNormaliser $normaliser, private readonly FeedLimits $limits) {}

    /**
     * @since 0.22.0
     */
    public function index(): View
    {
        $feeds = Feed::query()->orderBy('title')->orderBy('id')->get();

        return view('feeds.index', [
            'feeds' => $feeds,
            'maxBacklog' => (int) config('docket.feeds.per_poll'),
            'usage' => [
                'Today' => [$this->limits->savedToday(), $this->limits->perDay()],
                'Articles kept' => [$this->limits->heldCount(), $this->limits->held()],
                'Feeds' => [$feeds->count(), $this->limits->subscriptions()],
            ],
        ]);
    }

    /**
     * Subscribe, checking the feed at once so a wrong address is refused.
     *
     * @since 0.22.0
     */
    public function store(Request $request, FeedPoller $poller): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'backlog' => ['nullable', 'integer', 'min:0', 'max:'.(int) config('docket.feeds.per_poll')],
        ]);

        try {
            $url = $this->normaliser->clean($data['url']);
        } catch (InvalidUrlException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        $feed = $this->unlessBusy('url', fn (): Feed => $this->limits->exclusively(function () use ($url, $data): Feed {
            if (Feed::query()->where('url', $url)->exists()) {
                throw ValidationException::withMessages(['url' => 'You already follow that feed.']);
            }

            if ($this->limits->subscriptionRoom() === 0) {
                throw ValidationException::withMessages(['url' => $this->limits->refusal()]);
            }

            return Feed::query()->create(['url' => $url, 'backlog' => (int) ($data['backlog'] ?? 0)]);
        }));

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

        if ($this->limits->subscriptions() === 0) {
            throw ValidationException::withMessages(['opml' => $this->limits->refusal()]);
        }

        [$added, $skipped] = $this->unlessBusy('opml', fn (): array => $this->limits->exclusively(function () use ($listed): array {
            $room = $this->limits->subscriptionRoom();
            $added = $skipped = 0;

            foreach ($listed as $entry) {
                try {
                    $url = $this->normaliser->clean($entry['url']);
                } catch (InvalidUrlException) {
                    $skipped++;

                    continue;
                }

                if (strlen($url) > 2048 || ($room !== null && $added >= $room) || Feed::query()->where('url', $url)->exists()) {
                    $skipped++;

                    continue;
                }

                Feed::query()->create(['url' => $url, 'title' => $entry['title']]);
                $added++;
            }

            return [$added, $skipped];
        }));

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

    /**
     * Turns a wait for the feed lock that ran out into a message on the form.
     *
     * @since 0.23.0
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function unlessBusy(string $field, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([$field => __(':app is busy saving from your feeds. Try again in a minute.')]);
        }
    }
}
