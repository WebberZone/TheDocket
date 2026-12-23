<?php

namespace App\Services\Feeds;

use App\Enums\Feature;
use App\Enums\ItemSource;
use App\Exceptions\FetchFailedException;
use App\Exceptions\InvalidUrlException;
use App\Exceptions\UsageLimitReached;
use App\Jobs\PollFeed;
use App\Models\Feed;
use App\Models\Item;
use App\Services\Features;
use App\Services\Fetching\FetchedResponse;
use App\Services\Fetching\SafeHttpClient;
use App\Services\ItemSaver;
use App\Services\UrlNormaliser;
use Illuminate\Contracts\Cache\LockTimeoutException;

/**
 * Checks a feed and saves what is new to the Inbox. An entry already in the
 * library, the Trash included, is left as it is.
 *
 * @since 0.22.0
 */
class FeedPoller
{
    private const ACCEPT = 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.8, */*;q=0.1';

    /** Entry hashes remembered per feed. */
    private const SEEN = 1000;

    public function __construct(
        private readonly SafeHttpClient $http,
        private readonly FeedParser $parser,
        private readonly ItemSaver $saver,
        private readonly UrlNormaliser $normaliser,
        private readonly FeedLimits $limits,
    ) {}

    /**
     * Queue a job for every feed that is due, claiming each so the next run
     * does not queue it again.
     *
     * @since 0.22.0
     */
    public function dispatchDue(): int
    {
        // Only a plan without feeds gives a limit of none.
        if (! app(Features::class)->enabled(Feature::Feeds) || $this->limits->subscriptions() === 0) {
            return 0;
        }

        $due = Feed::query()
            ->where(fn ($query) => $query->whereNull('next_check_at')->orWhere('next_check_at', '<=', now()))
            ->orderBy('next_check_at')
            ->pluck('id');

        foreach ($due as $id) {
            Feed::query()->whereKey($id)->update(['next_check_at' => now()->addMinutes($this->interval())]);
            PollFeed::dispatch($id);
        }

        return $due->count();
    }

    /**
     * Check a feed, recording a failure on it rather than throwing.
     *
     * @since 0.22.0
     */
    public function check(Feed $feed): void
    {
        try {
            $this->poll($feed);
        } catch (FetchFailedException|FeedException $e) {
            $failures = min(24, $feed->failures + 1);
            $feed->update([
                'failures' => $failures,
                'last_error' => mb_substr($e->getMessage(), 0, 500),
                'last_checked_at' => now(),
                // A feed that keeps failing is asked less and less often.
                'next_check_at' => now()->addMinutes($this->interval() * $failures),
            ]);
        }
    }

    /**
     * @since 0.22.0
     *
     * @return int entries saved
     *
     * @throws FetchFailedException
     * @throws FeedException
     */
    public function poll(Feed $feed): int
    {
        $response = $this->http->get(
            $feed->url,
            (int) config('docket.feeds.max_kb') * 1024,
            self::ACCEPT,
            headers: array_filter(['If-None-Match' => $feed->etag, 'If-Modified-Since' => $feed->last_modified]),
        );

        $checked = ['failures' => 0, 'last_error' => null, 'last_checked_at' => now(), 'next_check_at' => now()->addMinutes($this->interval())];

        if ($response->status === 304) {
            $feed->update($checked);

            return 0;
        }

        $parsed = $this->parser->parse($response->body, $response->url);

        try {
            return $this->limits->exclusively(function () use ($feed, $parsed, $response, $checked): int {
                // Unfollowed while it was being read.
                return Feed::query()->whereKey($feed->id)->exists() ? $this->keep($feed->refresh(), $parsed, $response, $checked) : 0;
            });
        } catch (LockTimeoutException) {
            // Another check holds the lock: the next one reads this feed again.
            return 0;
        }
    }

    /**
     * Save what is new and fits the limits. What a feed limit leaves out is
     * marked seen and counted, so no backlog builds up.
     *
     * @since 0.23.0
     *
     * @param  array{title: string|null, site: string|null, entries: list<array{key: string, url: string, title: string|null}>}  $parsed
     * @param  array<string, mixed>  $checked
     * @return int entries saved
     */
    private function keep(Feed $feed, array $parsed, FetchedResponse $response, array $checked): int
    {
        $seen = array_flip($feed->seen ?? []);
        $new = array_values(array_filter($parsed['entries'], fn (array $entry): bool => ! isset($seen[$entry['key']])));

        // Entries still listed go to the end, so trimming forgets older ones first.
        foreach ($parsed['entries'] as $entry) {
            if (isset($seen[$entry['key']])) {
                unset($seen[$entry['key']]);
                $seen[$entry['key']] = true;
            }
        }

        // On the first check only the newest few are wanted; the rest are old.
        if ($feed->seen === null) {
            foreach (array_slice($new, $feed->backlog) as $entry) {
                $seen[$entry['key']] = true;
            }

            $new = array_slice($new, 0, $feed->backlog);
        }

        $fresh = [];

        foreach ($new as $entry) {
            try {
                $url = $this->normaliser->normalise($this->normaliser->clean($entry['url']));
            } catch (InvalidUrlException) {
                $seen[$entry['key']] = true;

                continue;
            }

            if (isset($fresh[$url]) || Item::withTrashed()->where('normalized_url', $url)->exists()) {
                $seen[$entry['key']] = true;

                continue;
            }

            $fresh[$url] = $entry;
        }

        $fresh = array_values($fresh);
        $room = $this->limits->room();
        $skipped = 0;

        if ($room !== null && count($fresh) > $room) {
            foreach (array_slice($fresh, $room) as $entry) {
                $seen[$entry['key']] = true;
                $skipped++;
            }

            $fresh = array_slice($fresh, 0, $room);
        }

        $batch = array_slice($fresh, 0, (int) config('docket.feeds.per_poll'));
        $complete = count($batch) === count($fresh);
        $saved = 0;

        // Oldest first, so the newest ends up at the top of the Inbox.
        foreach (array_reverse($batch) as $entry) {
            try {
                $this->saver->save($entry['url'], $entry['title'], [], ItemSource::Feed);
                $this->limits->recordSave();
                $saved++;
            } catch (InvalidUrlException) {
                // Nothing to save, now or later.
            } catch (UsageLimitReached $e) {
                $checked['last_error'] = mb_substr($e->getMessage(), 0, 500);
                $complete = false;
                break;
            }

            $seen[$entry['key']] = true;
        }

        // Without the validators the next check reads the whole feed again,
        // and so picks up whatever was left over.
        $feed->update($checked + [
            'title' => $feed->title ?? ($parsed['title'] === null ? null : mb_substr($parsed['title'], 0, 300)),
            'site_url' => $parsed['site'],
            'etag' => $complete ? $this->validator($response->etag, 500) : null,
            'last_modified' => $complete ? $this->validator($response->lastModified, 100) : null,
            'seen' => array_map('strval', array_slice(array_keys($seen), -self::SEEN)),
            'saved' => $feed->saved + $saved,
            'skipped' => $feed->skipped + $skipped,
        ]);

        return $saved;
    }

    private function validator(?string $value, int $limit): ?string
    {
        return $value === null || $value === '' || strlen($value) > $limit ? null : $value;
    }

    private function interval(): int
    {
        return max(15, (int) config('docket.feeds.interval_minutes'));
    }
}
