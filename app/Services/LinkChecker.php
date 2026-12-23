<?php

namespace App\Services;

use App\Enums\Feature;
use App\Exceptions\FetchFailedException;
use App\Exceptions\ResponseTooLargeException;
use App\Exceptions\UnsafeUrlException;
use App\Jobs\CheckLink;
use App\Models\Item;
use App\Services\Fetching\SafeHttpClient;

/**
 * Notices saved links whose original page has stopped answering.
 *
 * @since 0.22.0
 */
class LinkChecker
{
    /** Failed checks in a row before a link is called broken. */
    public const FAILURES = 3;

    public function __construct(private readonly SafeHttpClient $http) {}

    /**
     * Queue the links that are due, claiming each so the next run does not
     * queue it again.
     *
     * @since 0.22.0
     */
    public function dispatchDue(): int
    {
        if (! app(Features::class)->enabled(Feature::LinkChecks)) {
            return 0;
        }

        $due = Item::query()->linked()->withoutBodies()
            ->where(fn ($query) => $query->whereNull('link_next_check_at')->orWhere('link_next_check_at', '<=', now()))
            ->orderBy('link_next_check_at')->orderBy('id')
            ->limit((int) config('docket.link_check.per_run'))
            ->get();

        foreach ($due as $item) {
            $this->queue($item);
        }

        return $due->count();
    }

    /**
     * @since 0.22.0
     */
    public function queue(Item $item): void
    {
        // Only a claim: record() sets the real date once there is a result.
        $item->forceFill(['link_next_check_at' => now()->addDay()])->saveQuietly();
        CheckLink::dispatch($item);
    }

    /**
     * @since 0.22.0
     */
    public function check(Item $item): void
    {
        $url = $item->originalUrl();

        if ($url === null) {
            return;
        }

        $error = null;

        try {
            $status = $this->status($url);

            // A refusal to a robot says nothing about the page.
            if ($status === null || in_array($status, [401, 403, 408, 429], true)) {
                $this->skip($item);

                return;
            }

            if ($status >= 400) {
                $error = "The site responded with HTTP {$status}.";
            }
        } catch (UnsafeUrlException) {
            $this->skip($item);

            return;
        } catch (FetchFailedException $e) {
            $error = $e->getMessage();
        }

        $this->record($item, $error);
    }

    // Nothing learned: soon again while a failure is in doubt, otherwise in a week.
    private function skip(Item $item): void
    {
        $item->forceFill(['link_next_check_at' => now()->addDays($item->link_failures > 0 ? 1 : 7)])->saveQuietly();
    }

    // HEAD first; many servers refuse or mishandle it, so any error is asked again with GET.
    private function status(string $url): ?int
    {
        $maxBytes = max(1, (int) settings('fetch.max_kb')) * 1024;
        $timeout = (int) config('docket.link_check.timeout');

        try {
            $status = $this->http->status($url, 'HEAD', $maxBytes, $timeout);

            if ($status < 400) {
                return $status;
            }
        } catch (UnsafeUrlException $e) {
            throw $e;
        } catch (FetchFailedException) {
            // Try GET.
        }

        try {
            return $this->http->status($url, 'GET', $maxBytes, $timeout);
        } catch (ResponseTooLargeException) {
            return null;
        }
    }

    private function record(Item $item, ?string $error): void
    {
        $failures = $error === null ? 0 : min(1000, $item->link_failures + 1);
        // Sooner while unsure, then less and less often.
        $days = match (true) {
            $failures === 0 => (int) config('docket.link_check.interval_days'),
            $failures < self::FAILURES => $failures,
            default => min(90, $failures * 7),
        };

        $item->forceFill([
            'link_failures' => $failures,
            'link_error' => $error === null ? null : mb_substr($error, 0, 500),
            'link_broken_at' => $failures >= self::FAILURES ? ($item->link_broken_at ?? now()) : null,
            'link_checked_at' => now(),
            'link_next_check_at' => now()->addDays($days),
        ])->saveQuietly();
    }
}
