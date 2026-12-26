<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Enums\ImportFormat;
use App\Jobs\ImportPocketCsv;
use App\Models\Item;
use App\Services\Export\AutoExports;
use App\Services\Export\Exports;
use App\Services\Features;
use App\Services\Import\CsvConverter;
use App\Services\Import\DocketJsonConverter;
use App\Services\Import\FormatDetector;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketExportArchive;
use App\Services\PocketImporter;
use App\Services\Restore\DocketZip;
use App\Services\SchedulerHeartbeat;
use App\Support\Uploads;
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

    public const STARTED = 'Your import has started. Links appear in your Inbox as it works through the file; this page shows its progress.';

    /** Session key holding the folder of a CSV waiting for its columns. */
    protected const PENDING = 'import.pending';

    protected const ALREADY_RUNNING = 'An import is already running. Wait for it to finish, then upload the next file.';

    public function index(ImportStatus $status, Exports $exports, AutoExports $automatic): View
    {
        $exports->purge();
        $exports->resume();
        $this->resumeStalledImport($status);
        $status->discardPending(ImportStatus::PENDING_HOURS);
        $import = $status->current();

        return view('import.index', [
            'itemCount' => Item::query()->count(),
            'maxKb' => Uploads::limitKb((int) config('docket.import.max_kb')),
            'maxLargeKb' => Uploads::largeImportKb(),
            'schedulerHealthy' => app(SchedulerHeartbeat::class)->isHealthy(),
            'importNeedsPage' => ! self::hasQueueWorker(),
            'syncQueue' => config('queue.default') === 'sync',
            'import' => $import,
            'importSummary' => $import !== null ? ImportResult::fromArray($import['counts'])->summary() : null,
            'export' => $exports->current(),
            'exportReady' => $exports->file() !== null,
            'exportNeedsPage' => ! $exports->hasWorker(),
            'exportProgress' => $exports->progress(),
            'automatic' => $automatic->enabled() ? ['kept' => $automatic->kept(), 'message' => $automatic->current()['message'] ?? null, 'waiting' => ! $automatic->hasWorker()] : null,
            'feedsOn' => app(Features::class)->enabled(Feature::Feeds),
        ]);
    }

    /**
     * What to say when a file is too large for this server.
     *
     * @since 0.23.0
     */
    public static function tooLargeMessage(): string
    {
        $limit = Uploads::largeImportKb();

        return ($limit === null ? __('The upload failed. Try the file again.') : __('That file is too large. The most this server accepts is :size.', ['size' => Uploads::format($limit)]))
            .(config('docket.hosted') ? '' : ' '.__('To raise it, increase upload_max_filesize and post_max_size in PHP.'));
    }

    /**
     * Check the file's header here, so a wrong file is refused at once,
     * then import the rows in the background: a large export has tens of
     * thousands of them, more than one web request should try to handle.
     *
     * Pocket's ZIP is accepted as it downloaded: its CSV files are
     * unpacked and checked here, then imported one after another. Other
     * exports are recognized here and converted in the background.
     */
    public function store(Request $request, PocketImporter $importer, PocketExportArchive $archive, ImportStatus $status): RedirectResponse
    {
        $largest = Uploads::largeImportKb();
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,zip,json,html,htm', ...($largest === null ? [] : ['max:'.$largest])],
        ], [
            'file.mimes' => 'Upload a zip, CSV, JSON or bookmarks HTML file.',
            'file.uploaded' => self::tooLargeMessage(),
            'file.max' => self::tooLargeMessage(),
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
            return $this->startImport($request, $file, $importer, $archive, $status);
        } finally {
            $lock->release();
        }
    }

    protected function startImport(Request $request, UploadedFile $file, PocketImporter $importer, PocketExportArchive $archive, ImportStatus $status): RedirectResponse
    {
        if ($status->isRunning()) {
            return back()->withErrors(['file' => self::ALREADY_RUNNING]);
        }

        // Only the newest upload can still be waiting for its columns.
        $status->discardPending();

        $disk = Storage::disk('local');
        $upload = (string) $file->getRealPath();

        try {
            $backup = DocketZip::recognises($upload);
            $format = $backup ? ImportFormat::DocketJson : app(FormatDetector::class)->detect($upload);
            $limit = $format?->large() ? Uploads::largeImportKb() : Uploads::limitKb((int) config('docket.import.max_kb'));

            if ($limit !== null && $file->getSize() > $limit * 1024) {
                throw new RuntimeException(__('That file is larger than :size.', ['size' => Uploads::format($limit)]).match (true) {
                    ! $backup => '',
                    (bool) config('docket.hosted') => ' Contact support to restore it.',
                    default => ' Restore it with php artisan docket:import.',
                });
            }

            if ($backup) {
                app(DocketZip::class)->check($upload, app(Exports::class)->freeSpace($disk->path('')));
            }

            if ($format !== null) {
                $folder = 'imports/'.Str::uuid();
                $source = $file->storeAs($folder, 'source', 'local');

                if ($source === false || ! $disk->exists($source)) {
                    throw new RuntimeException(__(':app could not store the upload. Check that storage/app is writable.'));
                }

                // A CSV waits for its columns to be chosen before anything starts.
                if ($format === ImportFormat::Csv) {
                    app(CsvConverter::class)->preview($disk->path($source));
                    $request->session()->put(self::PENDING, $folder);

                    return redirect()->route('import.columns');
                }

                $target = $folder.'/'.($format === ImportFormat::DocketJson ? DocketJsonConverter::ITEMS : 'rows.csv');
                $files = [['path' => $target, 'offset' => 0, 'columns' => [], 'convert' => ['source' => $source, 'format' => $format->value]]];
            } elseif (PocketExportArchive::isZip($upload)) {
                // Only checked here (cheap: each CSV's first line). The
                // CSV files are unpacked by the import's background slices,
                // one at a time, so a large ZIP never holds this request.
                $entries = $archive->inspect($upload);
                $folder = 'imports/'.Str::uuid();
                $zip = $file->storeAs($folder, 'export.zip', 'local');

                if ($zip === false || ! $disk->exists($zip)) {
                    throw new RuntimeException(__(':app could not store the upload. Check that storage/app is writable.'));
                }

                $files = [];

                foreach ($entries as $position => $entry) {
                    $files[] = [
                        'path' => $folder.'/part-'.str_pad((string) $position, 4, '0', STR_PAD_LEFT).'.csv',
                        'offset' => 0,
                        'columns' => [],
                        'zip' => $zip,
                        'entry' => $entry,
                    ];
                }
            } else {
                [$columns, $offset] = $importer->header($upload);
                $path = $file->storeAs('imports', Str::uuid().'.csv', 'local');

                if ($path === false || ! $disk->exists($path)) {
                    return back()->withErrors(['file' => __(':app could not store the upload. Check that storage/app is writable.')]);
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

        return redirect()->route('import.index')->with('status', self::STARTED);
    }

    /**
     * Ask which column holds what.
     *
     * @since 0.22.0
     */
    public function columns(Request $request, CsvConverter $csv): View|RedirectResponse
    {
        $source = $this->pendingSource($request);

        if ($source === null) {
            return redirect()->route('import.index')->withErrors(['file' => 'Upload the file again.']);
        }

        try {
            $preview = $csv->preview(Storage::disk('local')->path($source));
        } catch (RuntimeException $e) {
            return redirect()->route('import.index')->withErrors(['file' => $e->getMessage()]);
        }

        return view('import.columns', $preview);
    }

    /**
     * Start importing the waiting CSV with the chosen columns.
     *
     * @since 0.22.0
     */
    public function storeColumns(Request $request, CsvConverter $csv, ImportStatus $status): RedirectResponse
    {
        $request->validate([
            'columns' => ['required', 'array:'.implode(',', array_keys(CsvConverter::FIELDS))],
            'columns.url' => ['required', 'integer', 'min:0'],
            'columns.*' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ], ['columns.url.required' => 'Choose which column holds the link.']);

        $lock = Cache::lock(self::UPLOAD_LOCK, 600);

        if (! $lock->get()) {
            return back()->withErrors(['columns.url' => self::ALREADY_RUNNING]);
        }

        try {
            $source = $this->pendingSource($request);

            if ($source === null) {
                return redirect()->route('import.index')->withErrors(['file' => 'Upload the file again.']);
            }

            if ($status->isRunning()) {
                return back()->withErrors(['columns.url' => self::ALREADY_RUNNING]);
            }

            $columns = array_map('intval', array_filter((array) $request->input('columns'), fn (mixed $value): bool => $value !== null && $value !== ''));

            try {
                $count = count($csv->preview(Storage::disk('local')->path($source), 0)['header']);
            } catch (RuntimeException $e) {
                return redirect()->route('import.index')->withErrors(['file' => $e->getMessage()]);
            }

            if (max($columns) >= $count) {
                return back()->withErrors(['columns.url' => 'That file does not have a column you chose. Choose the columns again.']);
            }

            $status->start([['path' => dirname($source).'/rows.csv', 'offset' => 0, 'columns' => [], 'convert' => [
                'source' => $source, 'format' => ImportFormat::Csv->value, 'options' => ['columns' => $columns],
            ]]]);
            $request->session()->forget(self::PENDING);
            $this->queueImport();

            return redirect()->route('import.index')->with('status', self::STARTED);
        } finally {
            $lock->release();
        }
    }

    /**
     * The waiting CSV, unless another import has since cleared it away.
     */
    private function pendingSource(Request $request): ?string
    {
        $folder = $request->session()->get(self::PENDING);
        $source = is_string($folder) ? $folder.'/source' : null;

        return $source !== null && Storage::disk('local')->exists($source) ? $source : null;
    }

    /**
     * Queued where a queue worker runs; otherwise (no cron, or the sync
     * queue) a short slice after the response, and the Import page
     * carries on from there. Never the whole import inside the upload
     * request, which a host's request limit could cut off.
     */
    protected function queueImport(): void
    {
        if ($this->hasQueueWorker()) {
            dispatch(new ImportPocketCsv(1));

            return;
        }

        dispatch(new ImportPocketCsv(1, afterResponse: true))->afterResponse();
    }

    /**
     * A queue that something works through: not the sync driver, and the
     * scheduler (which drains it) is alive.
     */
    public static function hasQueueWorker(): bool
    {
        return config('queue.default') !== 'sync' && app(SchedulerHeartbeat::class)->isHealthy();
    }

    /**
     * With no queue worker (no cron, or the sync queue), each visit to this page (it refreshes itself
     * while an import runs) works one more slice after the response. The
     * same happens when a queued import has not moved for five minutes,
     * in case its worker died. The checkpoint's sequence number and the
     * job's lock keep two slices from doing the same work.
     */
    protected function resumeStalledImport(ImportStatus $status): void
    {
        $sequence = $status->resumableSequence();

        if ($sequence === null) {
            return;
        }

        if (! self::hasQueueWorker() || $status->secondsSinceUpdate() > 300) {
            dispatch(new ImportPocketCsv($sequence, afterResponse: true))->afterResponse();
        }
    }
}
