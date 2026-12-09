<?php

namespace Tests\Feature\ImportExport;

use App\Http\Controllers\ImportController;
use App\Jobs\FetchItemContent;
use App\Jobs\ImportPocketCsv;
use App\Models\Item;
use App\Models\User;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketExportArchive;
use App\Services\PocketImporter;
use App\Services\SchedulerHeartbeat;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
            return Storage::disk('local')->exists($job->path) && $job->offset > 0 && isset($job->columns['url']);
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

    public function test_the_import_page_shows_progress_and_the_last_result(): void
    {
        $user = User::factory()->create();
        $status = app(ImportStatus::class);
        $counts = ImportResult::fromArray(['created' => 120, 'existing' => 3, 'invalid' => 1, 'queued' => 120]);

        $status->progress($counts);
        $this->actingAs($user)->get('/import')
            ->assertSee('Import in progress.')
            ->assertSee('Imported 120 new links; 3 already saved; 1 skipped as invalid.');

        $status->finish($counts);
        $this->actingAs($user)->get('/import')->assertSee('Last import finished');
    }

    public function test_a_second_upload_waits_for_a_running_import(): void
    {
        Queue::fake();
        app(ImportStatus::class)->start();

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
        app(ImportStatus::class)->start();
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

    public function test_a_queued_slice_hands_the_rest_of_the_file_to_a_new_job(): void
    {
        Queue::fake([ImportPocketCsv::class]);
        Storage::disk('local')->put('imports/big.csv', 'unused');

        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldReceive('importRows')->once()->andReturnUsing(function (string $path, int $offset, array $columns, ImportResult $result): int {
            $result->created = 250;

            return 4096;
        });

        $job = new ImportPocketCsv('imports/big.csv', 40, ['url' => 1]);
        $job->setJob(Mockery::mock(Job::class));
        $job->handle($importer, app(ImportStatus::class));

        Queue::assertPushed(ImportPocketCsv::class, fn (ImportPocketCsv $next): bool => $next->offset === 4096 && $next->counts['created'] === 250);
        $this->assertSame('running', app(ImportStatus::class)->current()['state']);
        Storage::disk('local')->assertExists('imports/big.csv');
    }

    public function test_a_finished_part_hands_over_to_the_next_part_of_the_zip(): void
    {
        Queue::fake([ImportPocketCsv::class]);
        Storage::disk('local')->put('imports/abc/part-0000.csv', 'unused');
        Storage::disk('local')->put('imports/abc/part-0001.csv', 'unused');

        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldReceive('importRows')->once()->andReturnUsing(function (string $path, int $offset, array $columns, ImportResult $result): ?int {
            $result->created = 300;

            return null;
        });

        $next = ['path' => 'imports/abc/part-0001.csv', 'offset' => 40, 'columns' => ['url' => 1]];
        $job = new ImportPocketCsv('imports/abc/part-0000.csv', 40, ['url' => 1], [], [$next]);
        $job->setJob(Mockery::mock(Job::class));
        $job->handle($importer, app(ImportStatus::class));

        Queue::assertPushed(ImportPocketCsv::class, fn (ImportPocketCsv $job): bool => $job->path === $next['path'] && $job->remaining === [] && $job->counts['created'] === 300);
        Storage::disk('local')->assertMissing('imports/abc/part-0000.csv');
        Storage::disk('local')->assertExists('imports/abc/part-0001.csv');
        $this->assertSame('running', app(ImportStatus::class)->current()['state']);
    }

    public function test_a_failed_import_is_reported_on_the_page_and_its_upload_removed(): void
    {
        Storage::disk('local')->put('imports/broken.csv', 'unused');

        $importer = Mockery::mock(PocketImporter::class);
        $importer->shouldReceive('importRows')->andThrow(new RuntimeException('Could not read the import file.'));

        (new ImportPocketCsv('imports/broken.csv', 0, ['url' => 1]))->handle($importer, app(ImportStatus::class));

        $this->assertSame('failed', app(ImportStatus::class)->current()['state']);
        Storage::disk('local')->assertMissing('imports/broken.csv');
        $this->actingAs(User::factory()->create())->get('/import')->assertSee('Upload it again to carry on');
    }

    public function test_a_finished_import_removes_its_upload(): void
    {
        Queue::fake([FetchItemContent::class]);

        $this->actingAs(User::factory()->create())
            ->post('/import', ['file' => $this->upload(3)])
            ->assertSessionHas('status', 'Imported 3 new links; 0 already saved; 0 skipped as invalid. 3 queued for extraction.');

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
            ->assertSessionHas('status', 'Imported 5 new links; 0 already saved; 0 skipped as invalid. 5 queued for extraction.');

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
