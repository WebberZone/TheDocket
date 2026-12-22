<?php

namespace App\Services\Pdf;

use App\Enums\Feature;
use App\Enums\FetchStatus;
use App\Jobs\ExtractPdfText;
use App\Models\Item;
use App\Services\Features;
use App\Services\HtmlSanitiser;
use App\Services\Pdfs;
use App\Services\SchedulerHeartbeat;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Puts a stored PDF's text on its item, so search, highlights, listening,
 * offline copies and exports work as they do for an article.
 *
 * @since 0.22.0
 */
class PdfText
{
    public function __construct(
        private readonly PdfReader $reader,
        private readonly HtmlSanitiser $sanitiser,
        private readonly SchedulerHeartbeat $heartbeat,
    ) {}

    /**
     * Read the text later, if the stored file has not been read. Never fails
     * the save that asked for it.
     *
     * @since 0.22.0
     */
    public function dispatch(Item $item): void
    {
        if (! app(Features::class)->enabled(Feature::Pdfs)) {
            return;
        }

        if (! $this->isPending($item)) {
            return;
        }

        try {
            if (! app()->runningInConsole() && (config('queue.default') === 'sync' || ! $this->heartbeat->isHealthy())) {
                ExtractPdfText::dispatchAfterResponse($item);
            } else {
                ExtractPdfText::dispatch($item);
            }
        } catch (Throwable $exception) {
            Log::warning('Could not read the text of a PDF.', ['item' => $item->id, 'exception' => $exception::class]);
        }
    }

    /**
     * @since 0.22.0
     */
    public function isPending(Item $item): bool
    {
        return $item->pdf_bytes > 0 && $item->pdf_hash !== null && $item->pdf_hash !== $item->pdf_text_hash;
    }

    /**
     * @since 0.22.0
     */
    public function extract(Item $item): void
    {
        $item->refresh();

        if (! $this->isPending($item)) {
            return;
        }

        $hash = $item->pdf_hash;
        $pages = [];
        $note = null;
        $tried = true;
        $copy = (string) tempnam(sys_get_temp_dir(), 'docket-pdf');

        try {
            // The disk may be remote, and the readers need a file.
            file_put_contents($copy, Storage::disk(Item::disk())->readStream(Pdfs::path($item)));
            $result = $this->reader->read($copy);
            $pages = $result['pages'];
            $note = $result['truncated'] ? 'This PDF is very long, so only the first part of its text was kept.' : null;
        } catch (PdfTextException $e) {
            $note = $e->getMessage();
            $tried = ! $e->unavailable;
        } finally {
            @unlink($copy);
        }

        $html = $this->html($pages);
        $item = Item::withTrashed()->find($item->id);

        // Removed, or given another file, while this one was being read.
        if ($item === null || $item->pdf_hash !== $hash) {
            return;
        }

        $item->forceFill(['pdf_text_hash' => $tried ? $hash : null, 'pdf_text_note' => $note]);

        if ($html === '') {
            $item->pdf_text_note = $note ?? 'This PDF has no text layer, for example because it is a scan.';
            $item->save();

            return;
        }

        $text = HtmlSanitiser::toText($html);
        $words = HtmlSanitiser::wordCount($text);

        $item->forceFill([
            'content_html' => $html,
            'content_text' => $text,
            'excerpt' => Str::limit(str_replace("\n", ' ', $text), 280),
            'word_count' => $words,
            'reading_time' => $words > 0 ? (int) max(1, ceil($words / max(1, (int) settings('words_per_minute')))) : 0,
            'fetch_status' => FetchStatus::Fetched,
            'fetch_error' => null,
        ])->save();
    }

    /**
     * Escaped paragraphs only, with a rule between pages.
     *
     * @param  list<string>  $pages
     */
    private function html(array $pages): string
    {
        $html = [];

        foreach ($pages as $page) {
            $page = (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', str_replace(["\r\n", "\r"], "\n", mb_scrub($page)));
            // A word split at the end of a line.
            $page = (string) preg_replace('/(\p{L})[-\x{2010}\x{AD}]\n(\p{Ll})/u', '$1$2', $page);
            $paragraphs = '';

            foreach (preg_split('/\n\s*\n/u', $page) ?: [] as $paragraph) {
                $paragraph = trim((string) preg_replace('/\s+/u', ' ', $paragraph));

                if ($paragraph !== '') {
                    $paragraphs .= '<p>'.e($paragraph).'</p>';
                }
            }

            if ($paragraphs !== '') {
                $html[] = $paragraphs;
            }
        }

        return $html === [] ? '' : $this->sanitiser->sanitise(implode('<hr>', $html));
    }
}
