<?php

namespace App\Http\Controllers;

use App\Services\Export\PdfExports;
use App\Services\Export\PdfZipBuilder;
use App\Support\DisplayDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The media library's zip of every PDF kept.
 *
 * @since 0.23.0
 */
class PdfExportController extends Controller
{
    /**
     * @since 0.23.0
     */
    public function store(PdfExports $exports): RedirectResponse
    {
        abort_unless(PdfZipBuilder::items()->exists(), 404);

        try {
            $exports->start();
        } catch (RuntimeException $e) {
            return redirect()->route('media.index')->withErrors(['pdfs' => $e->getMessage()]);
        }

        return redirect()->route('media.index')->with('status', 'Your zip has been started. The download appears on this page when it is ready.');
    }

    /**
     * @since 0.23.0
     */
    public function show(PdfExports $exports): StreamedResponse
    {
        $path = $exports->file();
        abort_if($path === null, 404);

        return Storage::disk('local')->download($path, 'docket-pdfs-'.DisplayDate::local()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip']);
    }
}
