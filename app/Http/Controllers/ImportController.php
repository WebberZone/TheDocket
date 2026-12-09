<?php

namespace App\Http\Controllers;

use App\Jobs\ImportPocketCsv;
use App\Models\Item;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketExportArchive;
use App\Services\PocketImporter;
use App\Services\SchedulerHeartbeat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class ImportController extends Controller
{
    public const UPLOAD_LOCK = 'docket:import-upload';

    protected const ALREADY_RUNNING = 'An import is already running. Wait for it to finish, then upload the next file.';

    public function index(ImportStatus $status): View
    {
        $this->resumeStalledImport($status);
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
     *
     * Pocket's ZIP is accepted as it downloaded: its CSV files are
     * unpacked and checked here, then imported one after another.
     */
    public function store(Request $request, PocketImporter $importer, PocketExportArchive $archive, ImportStatus $status): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,zip', 'max:'.(int) config('docket.import.max_kb')],
        ], [
            'file.mimes' => 'Upload the zip from Pocket\'s export, or the CSV inside it.',
        ]);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            return back()->withErrors(['file' => 'Upload one file.']);
        }

        // Checking for a running import and starting one happen under one
        // lock, so two uploads sent together cannot both start.
        $lock = Cache::lock(self::UPLOAD_LOCK, 600);

        if (! $lock->get()) {
            return back()->withErrors(['file' => self::ALREADY_RUNNING]);
        }

        try {
            return $this->startImport($file, $importer, $archive, $status);
        } finally {
            $lock->release();
        }
    }

    protected function startImport(UploadedFile $file, PocketImporter $importer, PocketExportArchive $archive, ImportStatus $status): RedirectResponse
    {
        if ($status->isRunning()) {
            return back()->withErrors(['file' => self::ALREADY_RUNNING]);
        }

        $disk = Storage::disk('local');
        $upload = (string) $file->getRealPath();

        try {
            if (PocketExportArchive::isZip($upload)) {
                $folder = 'imports/'.Str::uuid();
                $files = $this->checked($importer, $archive->extractCsvFiles($upload, $disk->path($folder)), $folder);
            } else {
                [$columns, $offset] = $importer->header($upload);
                $path = $file->storeAs('imports', Str::uuid().'.csv', 'local');

                if ($path === false || ! $disk->exists($path)) {
                    return back()->withErrors(['file' => 'Docket could not store the upload. Check that storage/app is writable.']);
                }

                $files = [['path' => $path, 'offset' => $offset, 'columns' => $columns]];
            }
        } catch (RuntimeException $e) {
            if (isset($folder)) {
                $disk->deleteDirectory($folder);
            }

            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $status->start($files);
        $this->queueImport();

        $import = $status->current();

        return redirect()->route('import.index')->with('status', $import !== null && $import['state'] === 'finished'
            ? ImportResult::fromArray($import['counts'])->summary()
            : 'Your import has started. Links appear in your Inbox as it works through the file; this page shows its progress.');
    }

    /**
     * Check every unpacked CSV's header before anything is imported.
     *
     * @param  array<string, string>  $paths  name in the zip => absolute path under $folder
     * @return non-empty-list<array{path: string, offset: int, columns: array<string, int>}>
     */
    protected function checked(PocketImporter $importer, array $paths, string $folder): array
    {
        $files = [];

        foreach ($paths as $name => $path) {
            try {
                [$columns, $offset] = $importer->header($path);
            } catch (RuntimeException) {
                throw new RuntimeException(sprintf('%s in that zip is not a Pocket export CSV: it has no "url" column.', basename((string) $name)));
            }

            $files[] = ['path' => $folder.'/'.basename($path), 'offset' => $offset, 'columns' => $columns];
        }

        if ($files === []) {
            throw new RuntimeException('That zip has no CSV file in it. Upload the zip from Pocket\'s export.');
        }

        return $files;
    }

    /**
     * Queued where a queue is being worked; otherwise a short slice after
     * the response, and the Import page carries on from there.
     */
    protected function queueImport(): void
    {
        if (config('queue.default') === 'sync' || app(SchedulerHeartbeat::class)->isHealthy()) {
            dispatch(new ImportPocketCsv(1));

            return;
        }

        dispatch(new ImportPocketCsv(1, afterResponse: true))->afterResponse();
    }

    /**
     * With no queue worker, each visit to this page (it refreshes itself
     * while an import runs) works one more slice after the response. The
     * same happens when a queued import has not moved for five minutes,
     * in case its worker died. The checkpoint's sequence number and the
     * job's lock keep two slices from doing the same work.
     */
    protected function resumeStalledImport(ImportStatus $status): void
    {
        $sequence = $status->resumableSequence();

        if ($sequence === null || config('queue.default') === 'sync') {
            return;
        }

        if (! app(SchedulerHeartbeat::class)->isHealthy() || $status->secondsSinceUpdate() > 300) {
            dispatch(new ImportPocketCsv($sequence, afterResponse: true))->afterResponse();
        }
    }
}
