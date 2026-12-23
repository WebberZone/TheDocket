<?php

namespace Tests\Feature\ImportExport;

use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\User;
use App\Services\Export\ExportBuilder;
use App\Services\Import\JsonArrayReader;
use App\Services\ImportStatus;
use App\Support\UsageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Importing Docket's own JSON export.
 *
 * @since 0.22.0
 */
class DocketImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake([FetchItemContent::class]);
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create());
    }

    /**
     * @since 0.22.0
     */
    private function export(): string
    {
        $folder = Storage::disk('local')->path('exports/test');
        app(ExportBuilder::class)->build($folder, ExportBuilder::start());
        $zip = new ZipArchive();
        $zip->open($folder.'/'.ExportBuilder::ZIP, ZipArchive::RDONLY);
        $json = (string) $zip->getFromName('links.json');
        $zip->close();
        File::deleteDirectory($folder);

        return $json;
    }

    /**
     * @since 0.22.0
     */
    private function upload(string $contents, string $name = 'links.json'): void
    {
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent($name, $contents)])
            ->assertSessionHasNoErrors();
        // The test client runs after-response work when the request ends.
    }

    /**
     * @since 0.22.0
     */
    public function test_an_export_imports_with_its_state(): void
    {
        $item = Item::factory()->create([
            'url' => 'https://example.com/a',
            'normalized_url' => 'https://example.com/a',
            'title' => 'A "quoted" [title] {with} braces',
            'is_favourite' => true,
            'favourited_at' => '2026-02-01 10:00:00',
            'status' => 'archived',
            'archived_at' => '2026-03-01 10:00:00',
            'added_at' => '2026-01-01 10:00:00',
            'read_progress' => 0.5,
        ]);
        $item->attachTagNames(['php', 'sql']);
        $item->readingLists()->attach(ReadingList::query()->create(['name' => 'Later | maybe']));
        $item->addHighlight(['quote' => "Two\nlines, \"quoted\"", 'prefix' => 'before ', 'suffix' => ' after', 'note' => 'Why', 'created_at' => '2026-04-01 09:00:00']);
        $json = $this->export();
        Item::withTrashed()->forceDelete();
        ReadingList::query()->delete();

        $this->upload($json);

        $copy = Item::query()->sole();
        $this->assertSame('A "quoted" [title] {with} braces', $copy->title);
        $this->assertSame(['php', 'sql'], $copy->tags()->pluck('name')->all());
        $this->assertSame(['Later | maybe'], $copy->readingLists()->pluck('name')->all());
        $this->assertTrue($copy->is_favourite);
        $this->assertTrue($copy->isArchived());
        $this->assertSame(0.5, $copy->read_progress);
        $this->assertSame('2026-01-01 10:00:00', $copy->added_at->toDateTimeString());
        $this->assertSame('2026-03-01 10:00:00', $copy->archived_at->toDateTimeString());
        $this->assertSame('2026-02-01 10:00:00', $copy->favourited_at->toDateTimeString());
        $this->assertSame($item->source, $copy->source);
        $highlight = $copy->highlights()->sole();
        $this->assertSame(["Two\nlines, \"quoted\"", 'before ', ' after', 'Why'], [$highlight->quote, $highlight->prefix, $highlight->suffix, $highlight->note]);
        $this->assertSame('2026-04-01 09:00:00', $highlight->created_at->toDateTimeString());
        $this->upload($json);
        $this->assertDatabaseCount('highlights', 1);
        Queue::assertPushed(FetchItemContent::class, 1);
        $this->assertSame('finished', app(ImportStatus::class)->current()['state']);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    /**
     * @since 0.22.0
     */
    public function test_links_already_here_are_not_duplicated_and_a_trashed_one_stays_trashed(): void
    {
        $here = Item::factory()->create(['url' => 'https://example.com/here', 'normalized_url' => 'https://example.com/here']);
        $trashed = Item::factory()->create(['url' => 'https://example.com/trashed', 'normalized_url' => 'https://example.com/trashed']);
        $trashed->delete();

        $this->upload((string) json_encode(['format' => 'docket', 'version' => 1, 'items' => [
            ['url' => 'https://example.com/here', 'status' => 'archived', 'tags' => ['extra']],
            ['url' => 'https://example.com/trashed'],
            ['url' => 'javascript:alert(1)'],
        ]]));

        $this->assertSame(1, Item::query()->count());
        $this->assertSoftDeleted($trashed);
        $this->assertFalse($here->refresh()->isArchived());
        $this->assertSame(['extra'], $here->tags()->pluck('name')->all());
        $this->assertSame(['created' => 0, 'existing' => 2, 'invalid' => 1, 'queued' => 0], app(ImportStatus::class)->current()['counts']);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_hosted_item_limit_applies(): void
    {
        config(['docket.hosted' => true]);
        $this->app->instance(UsageLimits::class, new UsageLimits(items: 1));

        $this->upload('{"format":"docket","items":[{"url":"https://example.com/1","lists":["kept"]},{"url":"https://example.com/2","lists":["refused"]}]}');

        $this->assertSame(['kept'], ReadingList::query()->pluck('name')->all());
        $this->assertSame(1, Item::query()->count());
        $this->assertSame(1, app(ImportStatus::class)->current()['counts']['limited']);
    }

    /**
     * @since 0.22.0
     */
    public function test_other_and_broken_json_is_reported(): void
    {
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent('other.json', '{"a":1}')])
            ->assertSessionHasErrors('file');

        $this->upload('{"format":"docket","items":[{"url":"https://example.com/1"},{"url":');

        $this->assertSame('failed', app(ImportStatus::class)->current()['state']);
        $this->assertStringContainsString('cut off', app(ImportStatus::class)->current()['message']);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    /**
     * @since 0.22.0
     */
    public function test_objects_are_read_across_chunk_boundaries(): void
    {
        $items = [['url' => str_repeat('a\\"}', 40000)], ['url' => 'b', 'nested' => ['x' => [1, 2]]]];
        $handle = fopen('php://temp', 'w+');
        fwrite($handle, (string) json_encode(['format' => 'docket', 'items' => $items]));
        rewind($handle);

        $this->assertSame($items, iterator_to_array(app(JsonArrayReader::class)->objects($handle), false));

        $this->expectException(RuntimeException::class);
        $empty = fopen('php://temp', 'w+');
        iterator_to_array(app(JsonArrayReader::class)->objects($empty));
    }

    /**
     * @since 0.22.0
     */
    public function test_the_command_imports_a_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'docket');
        file_put_contents($path, '{"format":"docket","items":[{"url":"https://example.com/cli"}]}');

        $this->artisan('docket:import', ['file' => $path])->assertSuccessful();

        $this->assertSame(1, Item::query()->count());
        unlink($path);
    }
}
