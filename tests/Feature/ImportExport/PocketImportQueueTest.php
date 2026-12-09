<?php

namespace Tests\Feature\ImportExport;

use App\Enums\FetchStatus;
use App\Http\Controllers\ImportController;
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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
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

    public function test_with_no_working_cron_the_import_runs_after_the_response(): void
    {
        config(['queue.default' => 'database']);
        Bus::fake();

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => $this->upload(3)])
            ->assertRedirect('/import');

        Bus::assertDispatchedAfterResponse(ImportPocketCsv::class);
    }

    public function test_with_no_working_cron_every_part_of_a_zip_is_imported_after_the_response(): void
    {
        // A database queue that nothing works: only the after-response run.
        config(['queue.default' => 'database']);

        $zip = $this->zipFile([
            'part_000000.csv' => $this->csv(3),
            'part_000001.csv' => $this->csv(2, 100),
        ]);

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => UploadedFile::fake()->createWithContent('pocket.zip', (string) file_get_contents($zip))])
            ->assertRedirect('/import');

        $this->assertSame(5, Item::query()->count());
        $this->assertSame('finished', app(ImportStatus::class)->current()['state']);
        $this->assertSame(0, DB::table('jobs')->where('payload', 'like', '%ImportPocketCsv%')->count());
        $this->assertSame([], Storage::disk('local')->directories('imports'));
    }

    public function test_an_upload_waits_while_another_is_being_started(): void
    {
        Queue::fake();
        $held = Cache::lock(ImportController::UPLOAD_LOCK, 60);
        $this->assertTrue($held->get());

        $this->actingAs(User::factory()->create())
            ->from('/import')
            ->post('/import', ['file' => $this->upload(3)])
            ->assertSessionHasErrors(['file' => 'An import is already running. Wait for it to finish, then upload the next file.']);

        Queue::assertNothingPushed();
        $this->assertNull(app(ImportStatus::class)->current());
        $held->release();
    }

    public function test_a_failed_write_while_unpacking_is_an_error_not_a_short_file(): void
    {
        $this->assertFileExists('/dev/full');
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

    public function test_on_the_sync_queue_the_upload_request_does_not_import(): void
    {
        // QUEUE_CONNECTION=sync, as in the test environment.
        $this->assertSame('sync', config('queue.default'));
        Bus::fake();

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => $this->upload(3)])
            ->assertRedirect('/import');

        Bus::assertDispatchedAfterResponse(ImportPocketCsv::class, fn (ImportPocketCsv $job): bool => $job->afterResponse);
        Bus::assertNotDispatchedSync(ImportPocketCsv::class);
        $this->assertSame(0, Item::query()->count());
    }

    public function test_on_the_sync_queue_the_import_page_carries_an_import_on(): void
    {
        Queue::fake([FetchItemContent::class]);
        $path = 'imports/big.csv';
        Storage::disk('local')->put($path, (string) file_get_contents($this->csvFile(3)));
        [$columns, $offset] = app(PocketImporter::class)->header(Storage::disk('local')->path($path));
        app(ImportStatus::class)->start([['path' => $path, 'offset' => $offset, 'columns' => $columns]]);

        $this->actingAs(User::factory()->create())->get('/import')
            ->assertOk()
            ->assertSee('leave it open until it finishes');

        $this->assertSame(3, Item::query()->count());
        $this->assertSame('finished', app(ImportStatus::class)->current()['state']);
    }

    public function test_on_the_sync_queue_an_import_defers_fetches_to_the_database_queue(): void
    {
        // Not faked: on sync, a fetch dispatched normally would run here,
        // inside the slice, and reach for the network.
        $this->assertSame('sync', config('queue.default'));
        $path = 'imports/big.csv';
        Storage::disk('local')->put($path, (string) file_get_contents($this->csvFile(3)));
        [$columns, $offset] = app(PocketImporter::class)->header(Storage::disk('local')->path($path));
        app(ImportStatus::class)->start([['path' => $path, 'offset' => $offset, 'columns' => $columns]]);

        (new ImportPocketCsv(1, afterResponse: true))->handle(app(PocketImporter::class), app(ImportStatus::class));

        // Every link saved, none fetched, and each has its fetch waiting.
        $this->assertSame(3, Item::query()->where('fetch_status', FetchStatus::Pending)->count());
        $this->assertSame(3, DB::table('jobs')->where('payload', 'like', '%FetchItemContent%')->count());
        $this->assertSame(3, app(ImportStatus::class)->current()['counts']['queued']);
        $this->actingAs(User::factory()->create())->get('/import')
            ->assertSee('Fetching is deferred')
            ->assertSee('3 queued for extraction.');
    }

    public function test_on_the_sync_queue_a_link_is_never_saved_without_its_fetch(): void
    {
        // Queueing fails, as a process killed after saving would leave it.
        Schema::drop('jobs');

        $path = 'imports/big.csv';
        Storage::disk('local')->put($path, (string) file_get_contents($this->csvFile(3)));
        [$columns, $offset] = app(PocketImporter::class)->header(Storage::disk('local')->path($path));

        try {
            app(PocketImporter::class)->importRows(Storage::disk('local')->path($path), $offset, $columns, new ImportResult(), null, 'database');
            $this->fail('Queueing the fetch should have failed.');
        } catch (QueryException) {
        }

        $this->assertSame(0, Item::query()->count());
    }

    public function test_on_a_real_queue_an_import_slice_queues_the_fetches(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake([FetchItemContent::class]);
        $path = 'imports/big.csv';
        Storage::disk('local')->put($path, (string) file_get_contents($this->csvFile(3)));
        [$columns, $offset] = app(PocketImporter::class)->header(Storage::disk('local')->path($path));
        app(ImportStatus::class)->start([['path' => $path, 'offset' => $offset, 'columns' => $columns]]);

        (new ImportPocketCsv(1, afterResponse: true))->handle(app(PocketImporter::class), app(ImportStatus::class));

        Queue::assertPushed(FetchItemContent::class, 3);
        $this->actingAs(User::factory()->create())->get('/import')
            ->assertDontSee('Fetching is deferred');
    }

    public function test_the_upload_request_checks_a_zip_but_does_not_unpack_it(): void
    {
        Bus::fake();
        $zip = $this->zipFile(['part_000000.csv' => $this->csv(3), 'part_000001.csv' => $this->csv(2, 100)]);

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => UploadedFile::fake()->createWithContent('pocket.zip', (string) file_get_contents($zip))])
            ->assertSessionHasNoErrors();

        $files = Storage::disk('local')->allFiles('imports');
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('/export.zip', $files[0]);

        $checkpoint = app(ImportStatus::class)->current()['checkpoint'];
        $this->assertSame('part_000000.csv', $checkpoint['file']['entry']);
        $this->assertSame('part_000001.csv', $checkpoint['remaining'][0]['entry']);
        Bus::assertDispatchedAfterResponse(ImportPocketCsv::class);
    }

    public function test_an_unpack_interrupted_part_way_is_redone_on_the_next_visit(): void
    {
        Queue::fake([FetchItemContent::class]);
        $files = $this->storedZipImport(['part_000000.csv' => $this->csv(3), 'part_000001.csv' => $this->csv(2, 100)]);

        // A slice was killed while writing the first part: a cut-off file
        // on disk, the checkpoint still naming the ZIP entry, the status
        // left at "running".
        Storage::disk('local')->put($files[0]['path'], "title,url,time_added,cursor,tags,status\nArticle 1,https://exam");

        $this->actingAs(User::factory()->create())->get('/import')->assertOk();

        $this->assertSame('finished', app(ImportStatus::class)->current()['state']);
        $this->assertSame(5, Item::query()->count());
        $this->assertNull(Item::query()->where('url', 'like', '%exam')->where('url', 'not like', '%example%')->first());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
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

    public function test_a_new_upload_cleans_up_an_abandoned_unpack(): void
    {
        Bus::fake();
        $old = $this->storedZipImport(['part_000000.csv' => $this->csv(3)]);
        Storage::disk('local')->put($old[0]['path'], 'cut off');
        $this->travel(20)->minutes();

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => $this->upload(3)])
            ->assertSessionHasNoErrors();

        $this->assertFalse(Storage::disk('local')->exists(dirname($old[0]['path'])));
    }

    public function test_the_import_page_shows_progress_and_the_last_result(): void
    {
        $user = User::factory()->create();
        $status = app(ImportStatus::class);
        $counts = ImportResult::fromArray(['created' => 120, 'existing' => 3, 'invalid' => 1, 'queued' => 120]);

        $status->advance(2, ['file' => $this->checkpointFile('imports/big.csv'), 'remaining' => []], $counts);
        $this->actingAs($user)->get('/import')
            ->assertSee('Import in progress.')
            ->assertSee('Imported 120 new links; 3 already saved; 1 skipped as invalid.');

        $status->finish($counts);
        $this->actingAs($user)->get('/import')->assertSee('Last import finished');
    }

    public function test_a_second_upload_waits_for_a_running_import(): void
    {
        Queue::fake();
        app(ImportStatus::class)->start([$this->checkpointFile('imports/other.csv')]);

        $this->actingAs(User::factory()->create())
            ->from('/import')
            ->post('/import', ['file' => $this->upload(3)])
            ->assertRedirect('/import')
            ->assertSessionHasErrors(['file' => 'An import is already running. Wait for it to finish, then upload the next file.']);

        Queue::assertNothingPushed();
    }

    public function test_an_import_that_died_long_ago_does_not_block_a_new_one(): void
    {
        Queue::fake();
        app(ImportStatus::class)->start([$this->checkpointFile('imports/other.csv')]);
        $this->travel(ImportStatus::STALE_AFTER_MINUTES + 1)->minutes();

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => $this->upload(3)])
            ->assertSessionHasNoErrors();

        Queue::assertPushed(ImportPocketCsv::class);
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

    public function test_a_queued_slice_saves_a_checkpoint_and_queues_the_next(): void
    {
        Queue::fake([ImportPocketCsv::class]);
        Storage::disk('local')->put('imports/big.csv', 'unused');
        app(ImportStatus::class)->start([$this->checkpointFile('imports/big.csv')]);

        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldReceive('importRows')->once()->andReturnUsing(function (string $path, int $offset, array $columns, ImportResult $result): int {
            $result->created = 250;

            return 4096;
        });

        $this->onQueue(new ImportPocketCsv(1))->handle($importer, app(ImportStatus::class));

        $current = app(ImportStatus::class)->current();
        $this->assertSame(2, $current['sequence']);
        $this->assertSame(4096, $current['checkpoint']['file']['offset']);
        $this->assertSame(250, $current['counts']['created']);
        Queue::assertPushed(ImportPocketCsv::class, fn (ImportPocketCsv $next): bool => $next->sequence === 2);
        Storage::disk('local')->assertExists('imports/big.csv');
    }

    public function test_a_slice_carries_on_into_the_next_part_of_the_zip(): void
    {
        Queue::fake([ImportPocketCsv::class]);
        Storage::disk('local')->put('imports/abc/part-0000.csv', 'unused');
        Storage::disk('local')->put('imports/abc/part-0001.csv', 'unused');
        app(ImportStatus::class)->start([
            $this->checkpointFile('imports/abc/part-0000.csv'),
            $this->checkpointFile('imports/abc/part-0001.csv'),
        ]);

        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldReceive('importRows')->twice()->andReturnUsing(function (string $path, int $offset, array $columns, ImportResult $result): ?int {
            $result->created += 300;

            return str_ends_with($path, 'part-0000.csv') ? null : 8192;
        });

        $this->onQueue(new ImportPocketCsv(1))->handle($importer, app(ImportStatus::class));

        $checkpoint = app(ImportStatus::class)->current()['checkpoint'];
        $this->assertSame('imports/abc/part-0001.csv', $checkpoint['file']['path']);
        $this->assertSame(8192, $checkpoint['file']['offset']);
        $this->assertSame([], $checkpoint['remaining']);
        Storage::disk('local')->assertMissing('imports/abc/part-0000.csv');
        Queue::assertPushed(ImportPocketCsv::class, fn (ImportPocketCsv $next): bool => $next->sequence === 2);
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

    public function test_on_the_database_queue_a_link_is_never_saved_without_its_fetch(): void
    {
        config(['queue.default' => 'database']);
        // Queueing fails, as a process killed after saving would leave it.
        Schema::drop('jobs');

        try {
            app(PocketImporter::class)->import($this->csvFile(3));
            $this->fail('Queueing the fetch should have failed.');
        } catch (QueryException) {
        }

        $this->assertSame(0, Item::query()->count());
    }

    public function test_an_import_is_marked_finished_before_its_files_are_deleted(): void
    {
        Queue::fake([FetchItemContent::class]);
        $path = 'imports/abc/part-0000.csv';
        Storage::disk('local')->put($path, $this->csv(2));
        [$columns, $offset] = app(PocketImporter::class)->header(Storage::disk('local')->path($path));
        app(ImportStatus::class)->start([['path' => $path, 'offset' => $offset, 'columns' => $columns]]);

        // Record whether the file still existed when each state was saved.
        $fileThere = [];
        Setting::saved(function (Setting $setting) use (&$fileThere, $path): void {
            if ($setting->key === ImportStatus::KEY) {
                $fileThere[$setting->value['state']] = Storage::disk('local')->exists($path);
            }
        });

        (new ImportPocketCsv(1, afterResponse: true))->handle(app(PocketImporter::class), app(ImportStatus::class));

        $this->assertTrue($fileThere['finished']);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_starting_an_import_clears_files_left_by_an_earlier_one(): void
    {
        $disk = Storage::disk('local');
        $disk->put('imports/orphan/part-0000.csv', 'left by a killed upload');
        $disk->put('imports/old.csv', 'left by a killed upload');
        $disk->put('imports/cli-abc/part-0000.csv', 'a command-line import running now');
        $disk->put('imports/new/part-0000.csv', 'this upload');

        app(ImportStatus::class)->start([$this->checkpointFile('imports/new/part-0000.csv')]);

        $this->assertFalse($disk->exists('imports/orphan'));
        $disk->assertMissing('imports/old.csv');
        $disk->assertExists('imports/cli-abc/part-0000.csv');
        $disk->assertExists('imports/new/part-0000.csv');
    }

    public function test_with_no_cron_a_slice_stops_at_its_checkpoint_and_the_import_page_carries_on(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake([FetchItemContent::class]);
        $path = 'imports/big.csv';
        Storage::disk('local')->put($path, (string) file_get_contents($this->csvFile(3)));
        [$columns, $offset] = app(PocketImporter::class)->header(Storage::disk('local')->path($path));
        app(ImportStatus::class)->start([['path' => $path, 'offset' => $offset, 'columns' => $columns]]);

        // A slice that runs out of time before the end: checkpoint, no queue.
        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldReceive('importRows')->once()->andReturn($offset);
        (new ImportPocketCsv(1, afterResponse: true))->handle($importer, app(ImportStatus::class));

        $this->assertSame(2, app(ImportStatus::class)->current()['sequence']);
        $this->assertSame(0, DB::table('jobs')->where('payload', 'like', '%ImportPocketCsv%')->count());

        // Opening the Import page works the next slice after the response.
        $this->actingAs(User::factory()->create())->get('/import')
            ->assertOk()
            ->assertSee('<meta http-equiv="refresh" content="15">', false)
            ->assertSee('leave it open until it finishes');

        $this->assertSame(3, Item::query()->count());
        $this->assertSame('finished', app(ImportStatus::class)->current()['state']);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_a_slice_killed_by_the_host_is_resumed_from_its_checkpoint(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake([FetchItemContent::class]);
        $path = 'imports/big.csv';
        Storage::disk('local')->put($path, (string) file_get_contents($this->csvFile(4)));
        [$columns, $offset] = app(PocketImporter::class)->header(Storage::disk('local')->path($path));
        app(ImportStatus::class)->start([['path' => $path, 'offset' => $offset, 'columns' => $columns]]);

        // The process running the first slice was killed: no cleanup ran,
        // the lock it held expired and the status still says running.
        $this->travel(20)->minutes();
        $this->assertFalse(app(ImportStatus::class)->isRunning());

        $this->actingAs(User::factory()->create())->get('/import')->assertOk();

        $this->assertSame(4, Item::query()->count());
        $this->assertSame('finished', app(ImportStatus::class)->current()['state']);
    }

    public function test_a_killed_queued_slice_resumes_from_its_checkpoint(): void
    {
        Queue::fake([ImportPocketCsv::class]);
        Storage::disk('local')->put('imports/big.csv', 'unused');
        app(ImportStatus::class)->start([$this->checkpointFile('imports/big.csv')]);

        // The worker or the cron URL's request was killed mid-slice; the
        // queue gives up on the job and calls failed().
        (new ImportPocketCsv(1))->failed(new RuntimeException('Killed'));

        $status = app(ImportStatus::class);
        $this->assertSame('running', $status->current()['state']);
        $this->assertSame(2, $status->current()['sequence']);
        $this->assertSame(1, $status->restarts());
        Storage::disk('local')->assertExists('imports/big.csv');
        Queue::assertPushed(ImportPocketCsv::class, fn (ImportPocketCsv $job): bool => $job->sequence === 2);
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

    public function test_a_new_upload_after_an_abandoned_import_removes_its_files(): void
    {
        Queue::fake();
        Storage::disk('local')->put('imports/old/part-0000.csv', 'unused');
        app(ImportStatus::class)->start([$this->checkpointFile('imports/old/part-0000.csv')]);
        $this->travel(20)->minutes();

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => $this->upload(3)])
            ->assertSessionHasNoErrors();

        $this->assertFalse(Storage::disk('local')->exists('imports/old'));
    }

    public function test_a_failed_import_is_reported_on_the_page_and_its_upload_removed(): void
    {
        Storage::disk('local')->put('imports/broken.csv', 'unused');
        app(ImportStatus::class)->start([$this->checkpointFile('imports/broken.csv')]);

        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldReceive('importRows')->andThrow(new RuntimeException('Could not read the import file.'));

        (new ImportPocketCsv(1))->handle($importer, app(ImportStatus::class));

        $this->assertSame('failed', app(ImportStatus::class)->current()['state']);
        Storage::disk('local')->assertMissing('imports/broken.csv');
        $this->actingAs(User::factory()->create())->get('/import')->assertSee('Upload it again to carry on');
    }

    public function test_a_finished_import_removes_its_upload(): void
    {
        Queue::fake([FetchItemContent::class]);

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => $this->upload(3)])
            ->assertSessionHas('status', ImportController::STARTED);

        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
        $this->assertSame('finished', app(ImportStatus::class)->current()['state']);
    }

    public function test_pockets_zip_is_imported_part_by_part_without_the_annotations(): void
    {
        Queue::fake([FetchItemContent::class]);

        $zip = $this->zipFile([
            'pocket/part_000001.csv' => $this->csv(2, 100),
            'pocket/part_000000.csv' => $this->csv(3),
            'pocket/annotations/part_000000.json' => '[]',
            '__MACOSX/pocket/._part_000000.csv' => 'junk',
        ]);

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => UploadedFile::fake()->createWithContent('pocket.zip', (string) file_get_contents($zip))])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', ImportController::STARTED);

        $this->assertSame(5, Item::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
        $this->assertSame([], Storage::disk('local')->directories('imports'));
    }

    public function test_a_zip_with_a_part_that_is_not_a_pocket_csv_is_refused_before_importing(): void
    {
        Queue::fake();

        $zip = $this->zipFile([
            'part_000000.csv' => $this->csv(3),
            'part_000001.csv' => "name,email\nA,a@example.com\n",
        ]);

        $this->actingAs(User::factory()->create())
            ->from('/import')
            ->post('/import', ['file' => UploadedFile::fake()->createWithContent('pocket.zip', (string) file_get_contents($zip))])
            ->assertSessionHasErrors(['file' => 'part_000001.csv in that zip is not a Pocket export CSV: it has no "url" column.']);

        Queue::assertNothingPushed();
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
        $this->assertSame([], Storage::disk('local')->directories('imports'));
    }

    public function test_a_zip_with_no_csv_is_refused(): void
    {
        $zip = $this->zipFile(['annotations/part_000000.json' => '[]']);

        $this->actingAs(User::factory()->create())
            ->from('/import')
            ->post('/import', ['file' => UploadedFile::fake()->createWithContent('pocket.zip', (string) file_get_contents($zip))])
            ->assertSessionHasErrors(['file' => 'That zip has no CSV file in it. Upload the zip from Pocket\'s export.']);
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

    public function test_a_zip_that_unpacks_past_the_cap_is_refused(): void
    {
        config(['docket.import.max_unzipped_kb' => 1]);
        // Highly compressible: a few hundred bytes zipped, 4 KB unpacked.
        $zip = $this->zipFile(['part_000000.csv' => "title,url\n".str_repeat('a', 4096)]);

        $this->actingAs(User::factory()->create())
            ->from('/import')
            ->post('/import', ['file' => UploadedFile::fake()->createWithContent('pocket.zip', (string) file_get_contents($zip))])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, Item::query()->count());
        $this->assertSame([], Storage::disk('local')->directories('imports'));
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

    public function test_the_command_imports_pockets_zip(): void
    {
        Queue::fake([FetchItemContent::class]);
        $zip = $this->zipFile(['part_000000.csv' => $this->csv(2), 'part_000001.csv' => $this->csv(2, 50)]);

        $this->artisan('docket:import-pocket', ['file' => $zip])->assertSuccessful();

        $this->assertSame(4, Item::query()->count());
        $this->assertSame([], Storage::disk('local')->directories('imports'));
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

    private function onQueue(ImportPocketCsv $job): ImportPocketCsv
    {
        $job->setJob(Mockery::mock(Job::class));

        return $job;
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
}
