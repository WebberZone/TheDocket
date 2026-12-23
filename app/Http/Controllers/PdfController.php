<?php

namespace App\Http\Controllers;

use App\Enums\FetchStatus;
use App\Enums\ItemSource;
use App\Exceptions\UsageLimitReached;
use App\Models\Item;
use App\Services\Pdf\PdfText;
use App\Services\Pdfs;
use App\Services\Rules;
use App\Services\Usage;
use App\Support\Uploads;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Uploading and reading PDFs.
 *
 * @since 0.22.0
 */
class PdfController extends Controller
{
    /**
     * An uploaded file has no web address, so it gets a reserved one made
     * from its contents; the same file twice is the same item, and attaches
     * itself to one restored from an export without it.
     *
     * @since 0.22.0
     */
    public function store(Request $request, Usage $usage, Pdfs $pdfs, Rules $rules): RedirectResponse
    {
        $limit = (int) Uploads::limitKb((int) config('docket.pdf.max_kb'));
        $tooLarge = __('That file is larger than :size.', ['size' => Uploads::format($limit)]);
        $request->validate(['pdf' => ['required', 'file', 'max:'.$limit]], ['pdf.uploaded' => $tooLarge, 'pdf.max' => $tooLarge]);
        $file = $request->file('pdf');
        $contents = (string) $file?->get();

        if (! Pdfs::looksLikePdf($contents)) {
            throw ValidationException::withMessages(['pdf' => 'That file is not a PDF.']);
        }

        $url = 'https://'.Item::PDF_HOST.'/'.hash('sha256', $contents);
        $find = fn (): ?Item => Item::withTrashed()->where('normalized_url', $url)->first();

        $attached = false;

        try {
            $item = $usage->exclusively(function () use ($usage, $pdfs, $file, $url, $contents, $find, &$attached): Item {
                if (($existing = $find()) !== null) {
                    if ($existing->isMissingPdf()) {
                        if (! $this->keep($pdfs, $existing, $contents)) {
                            throw new UsageLimitReached('The file was not attached: there is not enough storage left for this PDF.');
                        }

                        $attached = true;
                    }

                    return $existing;
                }

                $usage->assertCanSave();
                $name = pathinfo((string) $file?->getClientOriginalName(), PATHINFO_FILENAME);

                try {
                    $item = Item::query()->create([
                        'url' => $url,
                        'normalized_url' => $url,
                        'title' => mb_substr(trim(mb_scrub($name)), 0, 1000) ?: 'PDF',
                        'source' => ItemSource::Upload,
                        'fetch_status' => FetchStatus::NoArticle,
                        'fetched_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException $e) {
                    // The same file arrived twice at once and the other upload won.
                    return $find() ?? throw $e;
                }

                if (! $this->keep($pdfs, $item, $contents)) {
                    $item->forceDelete();

                    throw new UsageLimitReached('Nothing was saved: there is not enough storage left for this PDF.');
                }

                $usage->recordSave();

                return $item;
            });
        } catch (UsageLimitReached $e) {
            throw ValidationException::withMessages(['pdf' => $e->getMessage()]);
        }

        if (! $item->wasRecentlyCreated) {
            $item->restore();
            $item->unarchive();

            if ($attached) {
                app(PdfText::class)->dispatch($item);
            }

            return redirect()->route('items.show', $item)->with('status', $attached ? 'PDF attached to your saved item.' : 'You had already saved that PDF.');
        }

        $rules->apply($item);
        app(PdfText::class)->dispatch($item);

        return redirect()->route('items.show', $item)->with('status', 'PDF saved to your Inbox.');
    }

    /**
     * Store the file, leaving no new item behind if it cannot be written.
     */
    private function keep(Pdfs $pdfs, Item $item, string $contents): bool
    {
        try {
            return $pdfs->store($item, $contents);
        } catch (RuntimeException $e) {
            report($e);

            if ($item->wasRecentlyCreated) {
                $item->forceDelete();
            }

            throw ValidationException::withMessages(['pdf' => $e->getMessage()]);
        }
    }

    /**
     * @since 0.22.0
     */
    public function show(Item $item): StreamedResponse
    {
        abort_if($item->pdf_bytes === 0 || ! Storage::disk(Item::disk())->exists(Pdfs::path($item)), 404);

        return Storage::disk(Item::disk())->response(Pdfs::path($item), 'document.pdf', [
            'Content-Type' => 'application/pdf',
            // The browser's own viewer needs its styles; the file gets no script or network access to this site.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; object-src 'self'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
