<?php

namespace App\Http\Controllers;

use App\Services\Export\ExportBuilder;
use App\Services\Export\Exports;
use App\Services\Exporter;
use App\Support\DisplayDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /**
     * Pocket-shaped CSV: title, url, time_added, tags, status. ?for=spreadsheet
     * neutralizes cells a spreadsheet would run as formulas.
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
            'docket-export-'.DisplayDate::local()->format('Y-m-d').($forSpreadsheets ? '-spreadsheet' : '').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    /**
     * Links only: small enough to build while the browser waits.
     *
     * @since 0.23.0
     */
    public function links(ExportBuilder $builder): StreamedResponse|RedirectResponse
    {
        // A cancelled download must still reach the cleanup below.
        ignore_user_abort(true);

        // Named as a command line export, so the purge of old folders leaves it be.
        $folder = Storage::disk('local')->path(Exports::ROOT.'/cli-'.Str::random(12));
        $mask = umask(0077);

        try {
            $builder->build($folder, ExportBuilder::start(full: false));
        } catch (RuntimeException $e) {
            File::deleteDirectory($folder);

            return redirect()->route('import.index')->withErrors(['export' => $e->getMessage()]);
        } finally {
            umask($mask);
        }

        return response()->streamDownload(
            function () use ($folder): void {
                try {
                    readfile($folder.'/'.ExportBuilder::ZIP);
                } finally {
                    File::deleteDirectory($folder);
                }
            },
            'docket-links-'.DisplayDate::local()->format('Y-m-d').'.zip',
            ['Content-Type' => 'application/zip']
        );
    }

    /**
     * Start building the full library zip.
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

        return Storage::disk('local')->download($path, 'docket-full-'.DisplayDate::local()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip']);
    }
}
