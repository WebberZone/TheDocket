<?php

namespace Tests\Feature\ImportExport;

use App\Jobs\FetchItemContent;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\User;
use App\Services\Import\ImportRows;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\PocketImporter;
use App\Services\Usage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * wallabag, Omnivore, Instapaper and Raindrop. The fixtures are written by
 * hand from each format's documented shape, not from real exports.
 *
 * @since 0.22.0
 */
class ServiceImportTest extends TestCase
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
    private function upload(string $name, string $contents): void
    {
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent($name, $contents)])
            ->assertSessionHasNoErrors();
    }

    /**
     * @since 0.22.0
     */
    private function item(string $path): Item
    {
        return Item::query()->where('url', "https://example.com/{$path}")->firstOrFail();
    }

    /**
     * @since 0.22.0
     *
     * @param  array<string, string>  $entries
     */
    private function zip(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'omni');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /**
     * @since 0.22.0
     */
    public function test_wallabag_json(): void
    {
        $this->upload('All articles.json', (string) json_encode([
            ['id' => 1, 'is_archived' => 1, 'is_starred' => 1, 'tags' => ['php', 'sql'], 'title' => 'One', 'url' => 'https://example.com/one', 'content' => '<script>x</script>', 'created_at' => '2025-05-06T07:08:09+00:00'],
            ['id' => 2, 'is_archived' => 0, 'is_starred' => 0, 'tags' => [['label' => 'obj']], 'title' => 'Two', 'url' => 'https://example.com/two'],
        ]));

        $one = $this->item('one');
        $this->assertTrue($one->isArchived());
        $this->assertTrue($one->is_favourite);
        $this->assertSame(['php', 'sql'], $one->tags()->pluck('name')->all());
        $this->assertSame('2025-05-06 07:08:09', $one->added_at->toDateTimeString());
        $this->assertNull($one->content_html);
        $this->assertSame(['obj'], $this->item('two')->tags()->pluck('name')->all());
    }

    /**
     * @since 0.22.0
     */
    public function test_omnivore_zip(): void
    {
        $this->upload('export.zip', $this->zip([
            'metadata_0_to_20.json' => (string) json_encode([
                ['url' => 'https://example.com/a', 'title' => 'A', 'labels' => ['one'], 'state' => 'Archived', 'readingProgress' => 40, 'slug' => 'a-slug', 'savedAt' => '2024-01-02T00:00:00.000Z'],
                ['url' => 'https://example.com/deleted', 'state' => 'Deleted'],
            ]),
            'metadata_20_to_40.json' => '[{"url":"https://example.com/b","labels":[]}]',
            'contents/a.html' => '<p>copy</p>',
            'highlights/a-slug.md' => "> a **bold** [linked](https://example.com) highlight [↗️](https://omnivore.app/x)\n\n#tag\n\nMy note\n\n> second\n> line\n",
            'highlights/orphan.md' => '> nobody',
            'highlights/empty.md' => '',
            '../../evil.html' => 'x',
        ]));

        $this->assertSame(2, Item::query()->count());
        $a = $this->item('a');
        $this->assertTrue($a->isArchived());
        $this->assertSame(0.4, $a->read_progress);
        $this->assertSame(['one'], $a->tags()->pluck('name')->all());
        $this->assertSame([['a bold linked highlight', 'My note'], ['second line', null]], $a->highlights->map(fn ($h): array => [$h->quote, $h->note])->all());
        $this->assertSame(1, app(ImportStatus::class)->current()['counts']['highlightsUnmatched']);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    /**
     * @since 0.22.0
     */
    public function test_every_reason_highlights_are_left_behind_is_counted(): void
    {
        $item = Item::factory()->create(['url' => 'https://example.com/full', 'normalized_url' => 'https://example.com/full']);
        $now = now();
        Highlight::query()->insert(array_map(fn (int $i): array => ['item_id' => $item->id, 'quote' => "q{$i}", 'prefix' => '', 'suffix' => '', 'created_at' => $now, 'updated_at' => $now], range(1, Highlight::MAX_PER_ITEM)));

        $this->upload('export.zip', $this->zip([
            'metadata_0.json' => (string) json_encode([
                ['url' => 'https://example.com/full', 'slug' => 'full'],
                ['url' => 'https://example.com/empty', 'slug' => 'empty'],
                ['url' => 'https://example.com/gone', 'slug' => 'gone', 'state' => 'Deleted'],
                ['url' => 'not a link', 'slug' => 'bad'],
                ['slug' => 'none'],
            ]),
            'highlights/full.md' => '> one too many',
            'highlights/empty.md' => 'no quote here',
            'highlights/gone.md' => '> gone',
            'highlights/bad.md' => "> a\n\n> b",
            'highlights/none.md' => '> c',
            'highlights/orphan.md' => '> nobody',
        ]));

        $counts = app(ImportStatus::class)->current()['counts'];
        $this->assertSame([1, 1, 1, 3, 1], [$counts['highlightsCapped'], $counts['highlightsEmpty'], $counts['highlightsDeleted'], $counts['highlightsInvalid'], $counts['highlightsUnmatched']]);
        $summary = ImportResult::fromArray($counts)->summary();
        $this->assertStringContainsString('Highlight files of deleted links, not imported: 1.', $summary);
        $this->assertStringContainsString('because their link was invalid: 3.', $summary);
    }

    /**
     * @since 0.22.0
     */
    public function test_highlights_of_links_over_the_limit_are_counted(): void
    {
        $this->mock(Usage::class, fn ($mock) => $mock->shouldReceive('itemsRemaining')->andReturn(0));
        $path = tempnam(sys_get_temp_dir(), 'rows');
        $rows = new ImportRows($path);
        $rows->add(['url' => 'https://example.com/x', 'highlights' => [['quote' => 'a'], ['quote' => 'b']]]);
        $rows->close();

        $result = app(PocketImporter::class)->import($path);
        unlink($path);

        $this->assertSame(2, $result->highlightsLimited);
    }

    /**
     * @since 0.22.0
     */
    public function test_omnivore_highlights_keep_non_latin_characters(): void
    {
        $this->upload('export.zip', $this->zip([
            'metadata_0.json' => '[{"url":"https://example.com/a","slug":"a"}]',
            'highlights/a.md' => "> Это хорошо и Å ą\r\n\r\nхорошая заметка\n\n> 这是很好的内容 情報\n",
        ]));

        $this->assertSame(
            [['Это хорошо и Å ą', 'хорошая заметка'], ['这是很好的内容 情報', null]],
            $this->item('a')->highlights->map(fn ($h): array => [$h->quote, $h->note])->all(),
        );
    }

    /**
     * @since 0.22.0
     */
    public function test_an_omnivore_zip_cannot_unpack_past_the_cap(): void
    {
        config(['docket.import.max_unzipped_kb' => 1]);

        $this->upload('export.zip', $this->zip(['metadata_0.json' => '[{"url":"https://example.com/a","title":"'.str_repeat('a', 5000).'"}]']));

        $this->assertSame('failed', app(ImportStatus::class)->current()['state']);
        $this->assertSame(0, Item::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_instapaper_and_raindrop_csv_columns_are_filled_in(): void
    {
        foreach ([
            ["URL,Title,Selection,Folder,Timestamp\nhttps://example.com/i,I,,Archive,1700000000\n", ['url' => 0, 'title' => 1, 'folder' => 3, 'date' => 4]],
            ["id,title,note,excerpt,url,folder,tags,created,favorite\n1,R,,,https://example.com/r,Dev/PHP,\"a, b\",2025-01-01T00:00:00Z,true\n", ['url' => 4, 'title' => 1, 'folder' => 5, 'tags' => 6, 'date' => 7, 'favourite' => 8]],
        ] as [$csv, $columns]) {
            $this->post('/import', ['file' => UploadedFile::fake()->createWithContent('export.csv', $csv)])->assertRedirect('/import/columns');
            $guess = $this->get('/import/columns')->viewData('guess');
            $this->assertEquals($columns, $guess);
            $this->post('/import/columns', ['columns' => $guess])->assertSessionHasNoErrors();
        }

        $this->assertTrue($this->item('i')->isArchived());
        $raindrop = $this->item('r');
        $this->assertTrue($raindrop->is_favourite);
        $this->assertSame(['Dev/PHP'], $raindrop->readingLists()->pluck('name')->all());
        $this->assertSame(['a', 'b'], $raindrop->tags()->pluck('name')->all());
    }
}
