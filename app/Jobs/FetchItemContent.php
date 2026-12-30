<?php

namespace App\Jobs;

use App\Enums\Feature;
use App\Enums\FetchStatus;
use App\Enums\ItemSource;
use App\Exceptions\FetchFailedException;
use App\Exceptions\ResponseTooLargeException;
use App\Jobs\Middleware\LimitConcurrentFetches;
use App\Models\Item;
use App\Models\Rule;
use App\Services\Extraction\ArticleExtractor;
use App\Services\Features;
use App\Services\Fetching\SafeHttpClient;
use App\Services\HtmlSanitiser;
use App\Services\ImageLocaliser;
use App\Services\MediaIndex;
use App\Services\PageCopies\PageCopies;
use App\Services\Pdf\PdfText;
use App\Services\Pdfs;
use App\Services\Rules;
use App\Services\ScreenshotDispatcher;
use App\Services\ThumbnailService;
use App\Services\Usage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fetch a saved page, extract the article, sanitize it, download its
 * images and store the lot on the item.
 *
 * Failures the reader can act on (blocked address, not a web page, HTTP
 * 404, too large) are recorded on the item straight away; transient ones
 * (timeouts, 5xx) are retried with backoff and recorded once the attempts
 * run out. Either way the item stays in the list with its link, and the
 * reader can retry it.
 */
class FetchItemContent implements ShouldQueue
{
    use Queueable;

    /**
     * Image downloads can add up; this is the ceiling for the whole job.
     * The queue's retry_after (config/queue.php) must stay above it, or a
     * second worker picks the job up while the first is still running.
     */
    public int $timeout = 300;

    /**
     * Deleted before the worker got to it: nothing to do.
     */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Item $item) {}

    /**
     * One fetch per item at a time: a retry or refetch queued while an
     * earlier fetch of the same item is still running is dropped, not run
     * alongside it (the running one is about to store the article anyway).
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return LimitConcurrentFetches::forJob('item-'.$this->item->getKey(), $this->timeout);
    }

    public function tries(): int
    {
        return max(1, (int) settings('fetch.tries'));
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        $backoff = settings('fetch.backoff');

        return is_array($backoff) && $backoff !== [] ? array_values(array_map('intval', $backoff)) : [30];
    }

    public function handle(
        SafeHttpClient $http,
        ArticleExtractor $extractor,
        HtmlSanitiser $sanitiser,
        ImageLocaliser $images,
        ThumbnailService $thumbnails,
        MediaIndex $media,
        ScreenshotDispatcher $screenshots,
    ): void {
        // Run after the response on hosts without a queue: FPM would
        // otherwise cut the fetch at max_execution_time and a browser
        // disconnect would kill it. Harmless under the queue worker.
        @set_time_limit($this->timeout + 30);
        ignore_user_abort(true);

        $item = $this->item;

        // Nothing to fetch: the email or uploaded file is all there is.
        if ($item->hasNoPage()) {
            $item->forceFill(['fetch_status' => $item->hasArticle() ? FetchStatus::Fetched : FetchStatus::NoArticle, 'fetch_error' => null])->save();

            return;
        }

        $item->forceFill(['fetch_attempts' => $item->fetch_attempts + 1])->saveQuietly();
        $pdfsOn = app(Features::class)->enabled(Feature::Pdfs);

        try {
            // Only an address that says it is a PDF gets the larger limit.
            $isPdfAddress = $pdfsOn && str_ends_with(strtolower((string) parse_url($item->url, PHP_URL_PATH)), '.pdf');
            $response = $http->get(
                $item->url,
                max(1, (int) ($isPdfAddress ? config('docket.pdf.max_kb') : settings('fetch.max_kb'))) * 1024,
                'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5'
            );

            if (Pdfs::looksLikePdf($response->body) && ($pdfsOn || $item->pdf_bytes > 0)) {
                // With PDFs off, the copy already kept stays as it is.
                $pdfsOn ? $this->keepPdf($response->body) : $item->forceFill(['fetch_status' => $item->hasArticle() ? FetchStatus::Fetched : FetchStatus::NoArticle, 'fetch_error' => null])->save();

                return;
            }

            // The larger limit was for a PDF, and this is not one.
            $pageLimit = max(1, (int) settings('fetch.max_kb')) * 1024;

            if (strlen($response->body) > $pageLimit) {
                throw new ResponseTooLargeException('The page is larger than the '.number_format($pageLimit / 1024).' KB limit.', $pageLimit);
            }

            if (! $response->isHtml()) {
                throw FetchFailedException::permanent(
                    "This link is {$response->contentType}, not a web page, so there is no article to extract. The original link still works."
                );
            }

            $article = $extractor->extract($response->body, $response->url, $response->charset);
        } catch (FetchFailedException $e) {
            if ($e->permanent || $this->isFinalAttempt()) {
                $this->recordFailure($e->getMessage());

                return;
            }

            throw $e;
        }

        // Only the first: the point is to keep the page as it was, readable or not.
        if (app(Features::class)->enabled(Feature::PageCopies) && settings('page_copy.automatic') && $item->page_copy_at === null) {
            try {
                app(PageCopies::class)->dispatch($item);
            } catch (Throwable $exception) {
                Log::warning('Could not start the page copy.', ['item' => $item->id, 'exception' => $exception::class]);
            }
        }

        $html = $article->html !== null ? $sanitiser->sanitise($article->html) : '';

        $metadata = [
            'resolved_url' => $response->url !== $item->url ? $response->url : null,
            'author' => $article->author,
            'site_name' => $article->siteName,
            'lead_image_url' => $article->leadImageUrl,
            'language' => $article->language,
            'published_at' => $article->publishedAt,
            'excerpt' => $article->excerpt,
        ];

        if (trim(strip_tags($html, '<img>')) === '') {
            if ($article->linkHeavyLandingPage && $item->hasArticle()) {
                $this->recordFailure('The site now shows a landing page instead of the article.');

                return;
            }

            if ($article->linkHeavyLandingPage) {
                $previousLeadImage = $item->lead_image_path;
                $item->forceFill([
                    'lead_image_url' => null,
                    'lead_image_path' => null,
                    'content_html' => null,
                    'content_text' => null,
                    'word_count' => 0,
                    'reading_time' => 0,
                    'excerpt' => $article->excerpt ?? $item->excerpt,
                    'fetch_status' => FetchStatus::NoArticle,
                    'fetch_error' => null,
                ]);

                if ($this->shouldReplaceTitle($item) && $article->title !== null) {
                    $item->title = $article->title;
                }

                $item->save();
                $this->applyTitleRules($item);

                if (is_string($previousLeadImage)
                    && preg_match('/^[a-f0-9]{64}\.(?:png|jpe?g|gif|webp)$/i', $previousLeadImage) === 1
                    && $previousLeadImage !== $item->screenshot_path) {
                    Storage::disk(Item::disk())->delete($item->storageDirectory().'/'.$previousLeadImage);
                }
                if ($previousLeadImage !== $item->screenshot_path) {
                    $thumbnails->delete($item, $previousLeadImage);
                }

                $media->syncItem($item);

                try {
                    $screenshots->dispatch($item);
                } catch (Throwable $exception) {
                    Log::warning('Could not start the optional screenshot capture.', [
                        'item' => $item->id,
                        'exception' => $exception::class,
                    ]);
                }

                return;
            }

            // Nothing readable this time. Fill in only what was missing, so
            // a refresh of a page that has since changed or broken doesn't
            // wipe the details of the copy already saved.
            foreach ($metadata as $field => $value) {
                if ($value !== null && blank($item->getAttribute($field))) {
                    $item->setAttribute($field, $value);
                }
            }

            if ($this->shouldReplaceTitle($item) && $article->title !== null) {
                $item->title = $article->title;
            }

            $item->save();
            $this->applyTitleRules($item);
            $noText = 'Could not find any article text on this page. The original link still works.';

            // A page that was read and simply has no article is not a failed fetch.
            if ($item->hasArticle()) {
                $this->recordFailure($noText);
            } else {
                $item->forceFill(['fetch_status' => FetchStatus::NoArticle, 'fetch_error' => $noText])->save();
            }

            return;
        }

        $item->forceFill($metadata);

        if ($this->shouldReplaceTitle($item) && $article->title !== null) {
            $item->title = $article->title;
        }

        // Article text counts too: an import accepts links before their text exists.
        if (blank($item->content_html) && app(Usage::class)->storageFull()) {
            $item->save();
            $this->applyTitleRules($item);
            $this->recordFailure('There is not enough storage left to save this article. Make room in Storage, then refresh it.');

            return;
        }

        // One budget for the inline images and the lead image.
        $downloads = $images->forItem($item);
        $html = $downloads->localise($html);

        if ($downloads->wouldLose($html)) {
            $item->refresh();
            $this->recordFailure('Not refreshed, so its saved pictures are kept. To refresh it, turn on Save pictures with articles under Settings → Reading.');

            return;
        }

        $text = HtmlSanitiser::toText($html);
        $words = HtmlSanitiser::wordCount($text);
        $wordsPerMinute = max(1, (int) settings('words_per_minute'));

        $previousLeadImage = $item->lead_image_path;
        $leadImage = $downloads->lead($article->leadImageUrl);

        $item->forceFill([
            'content_html' => $html,
            'content_text' => $text,
            'excerpt' => $article->excerpt ?? Str::limit(str_replace("\n", ' ', $text), 280),
            'word_count' => $words,
            'reading_time' => $words > 0 ? (int) max(1, ceil($words / $wordsPerMinute)) : 0,
            'lead_image_path' => $leadImage,
            // Any text here is no longer the PDF's.
            'pdf_text_hash' => null,
            'pdf_text_note' => null,
            'fetch_status' => FetchStatus::Fetched,
            'fetch_error' => null,
            'fetched_at' => now(),
        ])->save();

        $this->applyTitleRules($item);

        if ($leadImage !== null) {
            $thumbnails->generate($item, $leadImage, $downloads->budget());
        }

        if ($previousLeadImage !== $leadImage && $previousLeadImage !== $item->screenshot_path) {
            $thumbnails->delete($item, $previousLeadImage);
        }

        $media->syncItem($item);

        try {
            $screenshots->dispatch($item);
        } catch (Throwable $exception) {
            Log::warning('Could not start the optional screenshot capture.', [
                'item' => $item->id,
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * Something unexpected (not a FetchFailedException) used up the last
     * attempt. Record it so the item doesn't sit at "pending" for ever.
     */
    public function failed(?Throwable $exception): void
    {
        if ($exception !== null) {
            report($exception);
        }

        $this->recordFailure('Extraction failed unexpectedly. Try again, or open the original link.');
    }

    /**
     * The link is a PDF: keep the file, and read its text afterward.
     *
     * @since 0.22.0
     */
    private function keepPdf(string $contents): void
    {
        $item = $this->item;

        if (! app(Pdfs::class)->store($item, $contents)) {
            $this->recordFailure('There is not enough storage left for this PDF. The original link still works.');

            return;
        }

        $name = rawurldecode(pathinfo((string) parse_url($item->url, PHP_URL_PATH), PATHINFO_FILENAME));

        if (trim((string) $item->title) === '' && $name !== '') {
            $item->title = mb_substr(mb_scrub($name), 0, 1000);
        }

        // The same file again keeps the text already read from it.
        $read = $item->pdf_text_hash === $item->pdf_hash && $item->hasArticle();
        $item->forceFill(['fetch_status' => $read ? FetchStatus::Fetched : FetchStatus::NoArticle, 'fetch_error' => null, 'fetched_at' => now()])->save();
        $this->applyTitleRules($item);
        app(PdfText::class)->dispatch($item);
    }

    protected function recordFailure(string $message): void
    {
        $this->item->forceFill([
            'fetch_status' => FetchStatus::Failed,
            'fetch_error' => mb_substr($message, 0, 1000),
        ])->save();
    }

    /**
     * A sync (or directly invoked) job has no retries to fall back on.
     */
    protected function isFinalAttempt(): bool
    {
        if ($this->job === null || $this->job instanceof SyncJob) {
            return true;
        }

        $queuedTries = config('docket.hosted') ? $this->job->maxTries() : null;

        return $this->attempts() >= ($queuedTries ?? $this->tries());
    }

    /**
     * A title rule cannot match before the page has given the link its title.
     *
     * @since 0.22.0
     */
    private function applyTitleRules(Item $item): void
    {
        if ($item->wasChanged('title')) {
            app(Rules::class)->apply($item, [Rule::TITLE]);
        }
    }

    /**
     * The extracted title wins over a missing one, a bare URL, or the
     * browser tab title a bookmarklet or share sheet sent along (which
     * usually carries the site name too). A title typed in by hand, or
     * one already replaced by an earlier fetch, is kept.
     */
    protected function shouldReplaceTitle(Item $item): bool
    {
        $title = trim((string) $item->title);

        return $title === ''
            || $title === $item->url
            || (in_array($item->source, [ItemSource::Bookmarklet, ItemSource::Share], true) && $item->fetched_at === null);
    }
}
