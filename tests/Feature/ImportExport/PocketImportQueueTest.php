<?php

namespace Tests\Feature\ImportExport;

use App\Jobs\FetchItemContent;
use App\Jobs\ImportPocketCsv;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketExportArchive;
use App\Services\PocketImporter;
use App\Services\SchedulerHeartbeat;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Browser uploads of a Pocket CSV import in the background, a time-boxed
 * slice per queued job, instead of inside the upload request.
 */
class PocketImportQueueTest extends TestCase
{
    use RefreshDatabase;

    private string $heartbeatDir;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->heartbeatDir = sys_get_temp_dir().'/docket-import-hb-'.Str::random(8);
        config(['docket.scheduler.heartbeat_path' => $this->heartbeatDir.'/heartbeat']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->heartbeatDir);

        parent::tearDown();
    }

    public function test_an_upload_is_queued_rather_than_imported_in_the_request(): void
    {
        config(['queue.default' => 'database']);
        app(SchedulerHeartbeat::class)->beat();
        Queue::fake();

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => $this->upload(3)])
            ->assertRedirect('/import')
            ->assertSessionHas('status', fn (string $status): bool => str_starts_with($status, 'Your import has started.'));

        $this->assertSame(0, Item::query()->count());
        $this->assertSame('running', app(ImportStatus::class)->current()['state']);

        Queue::assertPushed(ImportPocketCsv::class, function (ImportPocketCsv $job): bool {
            $checkpoint = app(ImportStatus::class)->current()['checkpoint'];

            return $job->sequence === 1 && ! $job->afterResponse
                && Storage::disk('local')->exists($checkpoint['file']['path'])
                && $checkpoint['file']['offset'] > 0 && isset($checkpoint['file']['columns']['url']);
        });
    }

    public function test_a_failed_write_while_unpacking_is_an_error_not_a_short_file(): void
    {
        if (! file_exists('/dev/full')) {
            $this->markTestSkipped('This test requires the /dev/full device.');
        }

        $zip = $this->zipFile(['part_000000.csv' => $this->csv(50)]);
        $folder = sys_get_temp_dir().'/docket-zip-'.Str::random(8);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($folder));

        // Every write fails as it would on a full disk.
        $archive = new class() extends PocketExportArchive
        {
            protected function openTarget(string $target)
            {
                return fopen('/dev/full', 'wb');
            }
        };

        $this->expectExceptionMessage('the server may be out of disk space');
        $archive->extractCsvFiles($zip, $folder);
    }

    public function test_the_size_cap_holds_while_unpacking_in_the_background(): void
    {
        $files = $this->storedZipImport(['part_000000.csv' => $this->csv(3), 'part_000001.csv' => $this->csv(30, 100)]);
        $archive = app(PocketExportArchive::class);

        // Earlier slices have already unpacked nearly the whole allowance.
        app(ImportStatus::class)->advance(1, ['file' => $files[0], 'remaining' => [$files[1]], 'unpacked' => $archive->budget() - 10], new ImportResult());

        (new ImportPocketCsv(1, afterResponse: true))->handle(app(PocketImporter::class), app(ImportStatus::class));

        $current = app(ImportStatus::class)->current();
        $this->assertSame('failed', $current['state']);
        $this->assertStringContainsString('That zip unpacks to more than', (string) $current['message']);
        $this->assertSame(0, Item::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_a_large_file_is_imported_in_resumable_slices(): void
    {
        Queue::fake([FetchItemContent::class]);
        $path = $this->csvFile(600);
        $importer = app(PocketImporter::class);
        [$columns, $offset] = $importer->header($path);
        $result = new ImportResult();

        // A deadline already passed: one chunk, then hand over.
        $next = $importer->importRows($path, $offset, $columns, $result, microtime(true) - 1);

        $this->assertNotNull($next);
        $this->assertSame(250, Item::query()->count());

        while ($next !== null) {
            $next = $importer->importRows($path, $next, $columns, $result, microtime(true) - 1);
        }

        $this->assertSame(600, Item::query()->count());
        $this->assertSame(600, $result->created);
        $this->assertSame(600, $result->queued);
        Queue::assertPushed(FetchItemContent::class, 600);
    }

    public function test_a_slice_killed_while_moving_between_zip_parts_leaves_a_usable_checkpoint(): void
    {
        Queue::fake([FetchItemContent::class]);
        $disk = Storage::disk('local');
        $files = [];

        foreach ([0, 1] as $part) {
            $path = "imports/abc/part-000{$part}.csv";
            $disk->put($path, $this->csv(2, $part * 100 + 1));
            [$columns, $offset] = app(PocketImporter::class)->header($disk->path($path));
            $files[] = ['path' => $path, 'offset' => $offset, 'columns' => $columns];
        }

        app(ImportStatus::class)->start($files);

        // The host kills the slice as it starts reading the second part. A
        // kill cannot be caught, so record exactly what it would leave
        // behind (the saved status and the files on disk) at that moment.
        $secondPart = (string) $disk->get('imports/abc/part-0001.csv');
        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldReceive('importRows')->andReturnUsing(function (string $path, int $offset, array $columns, ImportResult $result, ?float $deadline) use (&$snapshot, &$filesLeft): ?int {
            if (str_ends_with($path, 'part-0001.csv')) {
                $snapshot = app(ImportStatus::class)->current();
                $filesLeft = Storage::disk('local')->allFiles('imports');

                throw new RuntimeException('Killed');
            }

            return app(PocketImporter::class)->importRows($path, $offset, $columns, $result, $deadline);
        });

        (new ImportPocketCsv(1, afterResponse: true))->handle($importer, app(ImportStatus::class));

        $this->assertSame('imports/abc/part-0001.csv', $snapshot['checkpoint']['file']['path']);
        $this->assertSame(1, $snapshot['sequence']);
        $this->assertSame(['imports/abc/part-0001.csv'], $filesLeft);

        // Put back what the kill left and resume from it: nothing is lost.
        $disk->put('imports/abc/part-0001.csv', $secondPart);
        Setting::query()->where('key', ImportStatus::KEY)->update(['value' => $snapshot]);
        (new ImportPocketCsv(1, afterResponse: true))->handle(app(PocketImporter::class), app(ImportStatus::class));

        $this->assertSame('finished', app(ImportStatus::class)->current()['state']);
        $this->assertSame(4, Item::query()->count());
    }

    public function test_an_import_killed_repeatedly_without_progress_is_given_up(): void
    {
        Queue::fake([ImportPocketCsv::class]);
        Storage::disk('local')->put('imports/big.csv', 'unused');
        app(ImportStatus::class)->start([$this->checkpointFile('imports/big.csv')]);

        foreach (range(1, ImportPocketCsv::MAX_RESTARTS + 1) as $attempt) {
            (new ImportPocketCsv($attempt))->failed(new RuntimeException('Killed'));
        }

        $this->assertSame('failed', app(ImportStatus::class)->current()['state']);
        Storage::disk('local')->assertMissing('imports/big.csv');
        Queue::assertPushed(ImportPocketCsv::class, ImportPocketCsv::MAX_RESTARTS);
    }

    public function test_an_oversized_zip_entry_is_refused_before_its_header_is_read(): void
    {
        config(['docket.import.max_unzipped_kb' => 1]);
        // One enormous "first line", a few hundred bytes once compressed.
        $zip = $this->zipFile(['part_000000.csv' => str_repeat('a', 64 * 1024)."\n"]);

        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldNotReceive('readHeader');
        $this->app->instance(PocketImporter::class, $importer);

        $this->expectExceptionMessage('That zip unpacks to more than');
        app(PocketExportArchive::class)->inspect($zip);
    }

    public function test_a_header_line_is_read_only_up_to_its_limit(): void
    {
        // Within the size cap, but a first line far longer than any header.
        $zip = $this->zipFile(['part_000000.csv' => 'url,'.str_repeat('a', 4 * PocketImporter::MAX_HEADER_BYTES)."\n"]);

        $this->actingAs(User::factory()->create())
            ->from('/import')
            ->post('/import', ['file' => UploadedFile::fake()->createWithContent('pocket.zip', (string) file_get_contents($zip))])
            ->assertSessionHasErrors(['file' => 'part_000000.csv in that zip is not a Pocket export CSV: it has no "url" column.']);

        $handle = fopen('php://memory', 'r+');
        fwrite($handle, 'url,'.str_repeat('a', 4 * PocketImporter::MAX_HEADER_BYTES)."\nrow\n");
        rewind($handle);

        try {
            app(PocketImporter::class)->readHeader($handle);
            $this->fail('An over-long header line should be refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('first line is too long', $e->getMessage());
            $this->assertLessThanOrEqual(PocketImporter::MAX_HEADER_BYTES, ftell($handle));
        }
    }

    public function test_archive_paths_cannot_write_outside_the_import_folder(): void
    {
        $zip = $this->zipFile(['../../escape.csv' => $this->csv(1)]);
        $folder = sys_get_temp_dir().'/docket-zip-'.Str::random(8);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($folder));

        $written = app(PocketExportArchive::class)->extractCsvFiles($zip, $folder.'/inner');

        $this->assertSame([$folder.'/inner/part-0000.csv'], array_values($written));
        $this->assertFileDoesNotExist(dirname($folder).'/escape.csv');
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function zipFile(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pocketzip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $path;
    }

    private function csv(int $rows, int $from = 1): string
    {
        $lines = ['title,url,time_added,cursor,tags,status'];

        foreach (range($from, $from + $rows - 1) as $row) {
            $lines[] = "Article {$row},https://example.com/articles/{$row},1700000000,c{$row},,unread";
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Store a ZIP and start an import of it, as the upload request does.
     *
     * @param  array<string, string>  $entries
     * @return list<array{path: string, offset: int, columns: array<string, int>, zip: string, entry: string}>
     */
    private function storedZipImport(array $entries): array
    {
        $zip = 'imports/z1/export.zip';
        Storage::disk('local')->put($zip, (string) file_get_contents($this->zipFile($entries)));
        $files = [];

        foreach (app(PocketExportArchive::class)->inspect(Storage::disk('local')->path($zip)) as $position => $entry) {
            $files[] = ['path' => "imports/z1/part-000{$position}.csv", 'offset' => 0, 'columns' => [], 'zip' => $zip, 'entry' => $entry];
        }

        app(ImportStatus::class)->start($files);

        return $files;
    }

    /**
     * @return array{path: string, offset: int, columns: array<string, int>}
     */
    private function checkpointFile(string $path): array
    {
        return ['path' => $path, 'offset' => 40, 'columns' => ['url' => 1]];
    }

    private function upload(int $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('pocket.csv', (string) file_get_contents($this->csvFile($rows)));
    }

    private function csvFile(int $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pocket');
        $lines = ['title,url,time_added,tags,status'];

        foreach (range(1, $rows) as $row) {
            $lines[] = "Article {$row},https://example.com/articles/{$row},1700000000,,unread";
        }

        file_put_contents($path, implode("\n", $lines)."\n");
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $path;
    }

    public function test_an_overtaken_slice_does_nothing(): void
    {
        Storage::disk('local')->put('imports/big.csv', 'unused');
        app(ImportStatus::class)->start([$this->checkpointFile('imports/big.csv')]);
        app(ImportStatus::class)->advance(5, ['file' => $this->checkpointFile('imports/big.csv'), 'remaining' => []], new ImportResult());

        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldNotReceive('importRows');

        (new ImportPocketCsv(4, afterResponse: true))->handle($importer, app(ImportStatus::class));

        $this->assertSame(5, app(ImportStatus::class)->current()['sequence']);
    }

    public function test_a_slice_waits_while_another_holds_the_lock(): void
    {
        Storage::disk('local')->put('imports/big.csv', 'unused');
        app(ImportStatus::class)->start([$this->checkpointFile('imports/big.csv')]);
        $held = Cache::lock(ImportPocketCsv::LOCK, 60);
        $this->assertTrue($held->get());

        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldNotReceive('importRows');

        (new ImportPocketCsv(1, afterResponse: true))->handle($importer, app(ImportStatus::class));

        $this->assertSame(1, app(ImportStatus::class)->current()['sequence']);
        $held->release();
    }
}
