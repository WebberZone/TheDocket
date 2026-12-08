<?php

namespace App\Http\Controllers;

use App\Jobs\ImportPocketCsv;
use App\Models\Item;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketImporter;
use App\Services\SchedulerHeartbeat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class ImportController extends Controller
{
    public function index(ImportStatus $status): View
    {
        $import = $status->current();

        return view('import.index', [
            'itemCount' => Item::query()->count(),
            'maxKb' => (int) config('docket.import.max_kb'),
            'schedulerHealthy' => app(SchedulerHeartbeat::class)->isHealthy(),
            'import' => $import,
            'importSummary' => $import !== null ? ImportResult::fromArray($import['counts'])->summary() : null,
        ]);
    }

    /**
     * Check the file's header here, so a wrong file is refused at once,
     * then import the rows in the background: a large export has tens of
     * thousands of them, more than one web request should try to handle.
     */
    public function store(Request $request, PocketImporter $importer, ImportStatus $status): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:'.(int) config('docket.import.max_kb')],
        ], [
            'file.mimes' => 'Upload the .csv file from Pocket\'s export.',
        ]);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return back()->withErrors(['file' => 'Upload one CSV file.']);
        }

        if ($status->isRunning()) {
            return back()->withErrors(['file' => 'An import is already running. Wait for it to finish, then upload the next file.']);
        }

        try {
            [$columns, $offset] = $importer->header((string) $file->getRealPath());
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $path = $file->storeAs('imports', Str::uuid().'.csv', 'local');

        if ($path === false || ! Storage::disk('local')->exists($path)) {
            return back()->withErrors(['file' => 'Docket could not store the upload. Check that storage/app is writable.']);
        }

        $status->start();
        $this->queueImport(new ImportPocketCsv($path, $offset, $columns));

        $import = $status->current();

        return redirect()->route('import.index')->with('status', $import !== null && $import['state'] === 'finished'
            ? ImportResult::fromArray($import['counts'])->summary()
            : 'Your import has started. Links appear in your Inbox as it works through the file; this page shows its progress.');
    }

    /**
     * Queued where a queue is being worked; otherwise after the response,
     * the same choice FetchDispatcher makes for a single fetch.
     */
    protected function queueImport(ImportPocketCsv $job): void
    {
        if (config('queue.default') === 'sync' || app(SchedulerHeartbeat::class)->isHealthy()) {
            dispatch($job);

            return;
        }

        dispatch($job)->afterResponse();
    }
}
