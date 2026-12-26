<?php

namespace App\Http\Controllers;

use App\Services\Export\AutoExports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloading and deleting the exports made each week.
 *
 * @since 0.24.0
 */
class AutoExportController extends Controller
{
    /**
     * @since 0.24.0
     */
    public function show(string $date, AutoExports $exports): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($exports->path($date)), 404);

        return Storage::disk('local')->download($exports->path($date), 'docket-full-'.$date.'.zip', ['Content-Type' => 'application/zip']);
    }

    /**
     * @since 0.24.0
     */
    public function destroy(string $date, AutoExports $exports): RedirectResponse
    {
        Storage::disk('local')->delete($exports->path($date));

        return redirect()->route('import.index')->with('status', 'The automatic export was deleted.');
    }
}
