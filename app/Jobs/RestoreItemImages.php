<?php

namespace App\Jobs;

use App\Enums\Feature;
use App\Exceptions\FetchFailedException;
use App\Jobs\Middleware\LimitConcurrentFetches;
use App\Models\Item;
use App\Services\Features;
use App\Services\Fetching\SafeHttpClient;
use App\Services\ImageLocaliser;
use App\Services\MediaIndex;
use App\Services\Pdfs;
use App\Services\ThumbnailService;
use App\Services\Usage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Downloads again what an export does not carry for a restored link: its
 * preview image, the article images whose web addresses it kept and, for a
 * PDF saved from a link, the file. The text is left as restored, and anything
 * that fails is simply missing.
 *
 * @since 0.23.0
 */
class RestoreItemImages implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public bool $deleteWhenMissingModels = true;

    /**
     * @param  bool  $pdf  the link was to a PDF whose text is already restored
     */
    public function __construct(public Item $item, public bool $pdf = false) {}

    /**
     * @since 0.23.0
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        $middleware = [(new WithoutOverlapping('item-'.$this->item->getKey()))->dontRelease()->expireAfter($this->timeout + 60)];
        $limit = app(Usage::class)->limits()->concurrentFetches;

        if ($limit !== null) {
            $middleware[] = new LimitConcurrentFetches($limit);
        }

        return $middleware;
    }

    /**
     * @since 0.23.0
     */
    public function handle(ImageLocaliser $images, ThumbnailService $thumbnails, MediaIndex $media): void
    {
        @set_time_limit($this->timeout + 30);
        ignore_user_abort(true);

        if ($this->pdf) {
            $this->fetchPdf();
        }

        $item = $this->item->refresh();
        $original = $item->content_html;
        $downloads = $images->forItem($item);
        $html = $downloads->restore((string) $original);
        $lead = $item->lead_image_path === null ? $downloads->lead($item->lead_image_url) : null;

        // Only over the text they were downloaded for: a refresh meanwhile wins.
        if ($html !== (string) $original) {
            Item::query()->whereKey($item->id)->where('content_html', $original)->update(['content_html' => $html]);
        }

        if ($lead !== null && Item::query()->whereKey($item->id)->whereNull('lead_image_path')->update(['lead_image_path' => $lead]) === 1) {
            $thumbnails->generate($item->refresh(), $lead, $downloads->budget());
        }

        // Also after losing to a refresh, so the downloads are counted.
        $media->syncItem($item->refresh());
    }

    /**
     * Keep the file only if it is the one the restored text was read from, so
     * that nothing about the text changes.
     */
    private function fetchPdf(): void
    {
        if (! app(Features::class)->enabled(Feature::Pdfs) || (int) $this->item->pdf_bytes > 0) {
            return;
        }

        try {
            $body = app(SafeHttpClient::class)->get($this->item->url, max(1, (int) config('docket.pdf.max_kb')) * 1024, 'application/pdf,*/*;q=0.5')->body;
        } catch (FetchFailedException) {
            return;
        }

        $item = $this->item->refresh();

        if (Pdfs::looksLikePdf($body) && ($item->pdf_text_hash === null || $item->pdf_text_hash === hash('sha256', $body))) {
            app(Pdfs::class)->store($item, $body);
        }
    }
}
