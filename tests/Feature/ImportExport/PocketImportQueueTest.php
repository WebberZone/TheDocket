<?php

namespace Tests\Feature\ImportExport;

use App\Jobs\FetchItemContent;
use App\Jobs\ImportPocketCsv;
use App\Models\Item;
use App\Models\User;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketImporter;
use App\Services\SchedulerHeartbeat;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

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
