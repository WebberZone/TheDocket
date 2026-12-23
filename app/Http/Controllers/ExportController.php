<?php

namespace App\Http\Controllers;

use App\Services\Export\Exports;
use App\Services\Exporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /**
     * Pocket-shaped CSV: title, url, time_added, tags, status. ?for=spreadsheet
     * neutralises cells a spreadsheet would run as formulas.
     */
    public function csv(Request $request, Exporter $exporter): StreamedResponse
    {
        $forSpreadsheets = $request->query('for') === 'spreadsheet';

        return response()->streamDownload(
            function () use ($exporter, $forSpreadsheets): void {
                $handle = fopen('php://output', 'w');

                if ($handle !== false) {
                    $exporter->writeCsv($handle, $forSpreadsheets);
                    fclose($handle);
                }
            },
            'docket-export-'.now()->format('Y-m-d').($forSpreadsheets ? '-spreadsheet' : '').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    /**
     * Links only: small enough to stream as it is made.
     *
     * @since 0.23.0
     */
    public function links(Exporter $exporter): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($exporter): void {
                $handle = fopen('php://output', 'w');

                if ($handle !== false) {
                    $exporter->writeJson($handle, everything: false);
                    fclose($handle);
                }
            },
            'docket-links-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    /**
     * Start building the Everything zip.
     *
     * @since 0.23.0
     */
    public function start(Exports $exports): RedirectResponse
    {
        try {
            $exports->start();
        } catch (RuntimeException $e) {
            return redirect()->route('import.index')->withErrors(['export' => $e->getMessage()]);
        }

        return redirect()->route('import.index')->with('status', 'Your export has started. The download appears on this page when it is ready.');
    }

    /**
     * @since 0.23.0
     */
    public function download(Exports $exports): StreamedResponse
    {
        $path = $exports->file();
        abort_if($path === null, 404);

        return Storage::disk('local')->download($path, 'docket-everything-'.now()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip']);
    }
}
