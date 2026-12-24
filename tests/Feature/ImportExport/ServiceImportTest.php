<?php

namespace Tests\Feature\ImportExport;

use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\ImportStatus;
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
     * @since 0.23.0
     */
    public function test_linkwarden_json(): void
    {
        $export = (string) json_encode([
            'name' => 'me', 'collectionOrder' => [1, 2],
            'collections' => [
                ['id' => 3, 'name' => 'Child', 'parentId' => 2, 'links' => [
                    ['id' => 11, 'collectionId' => 3, 'name' => 'You&#39;re here', 'url' => 'https://example.com/child', 'description' => 'Read &amp; keep', 'createdAt' => '2025-06-24T05:24:31.751Z', 'tags' => [['name' => 'a {brace}']]],
                    ['id' => 12, 'collectionId' => 3, 'name' => 'A file', 'url' => null],
                ]],
                ['id' => 2, 'name' => 'Parent', 'parentId' => null, 'links' => []],
                ['id' => 1, 'name' => 'Unorganized', 'parentId' => null, 'links' => [['id' => 10, 'collectionId' => 1, 'url' => 'https://example.com/loose', 'tags' => []]]],
            ],
            'pinnedLinks' => [['id' => 11]],
        ]);
        $this->upload('backup.json', $export);
        $this->upload('backup.json', $export);

        $child = $this->item('child');
        $this->assertSame(["You're here", true, '2025-06-24'], [$child->title, $child->is_favourite, $child->added_at->toDateString()]);
        $this->assertSame('Read & keep', $child->note);
        $this->assertNull($this->item('loose')->note);
        $this->assertSame(['Parent/Child'], $child->readingLists->pluck('name')->all());
        $this->assertSame(['a {brace}'], $child->tags->pluck('name')->all());
        $this->assertCount(0, $this->item('loose')->readingLists);
        $this->assertSame(1, app(ImportStatus::class)->current()['counts']['noLink']);
    }

    /**
     * @since 0.23.0
     */
    public function test_karakeep_json(): void
    {
        $export = (string) json_encode([
            'bookmarks' => [
                ['createdAt' => 1700000000, 'note' => 'My own words', 'title' => 'Kept', 'tags' => ['one'], 'lists' => ['b', 's'], 'content' => ['type' => 'link', 'url' => 'https://example.com/kept'], 'archived' => true],
                ['createdAt' => 1700000000, 'title' => 'Note', 'tags' => [], 'content' => ['type' => 'text', 'text' => 'hi']],
                ['createdAt' => 1700000000, 'note' => 'Listed twice', 'title' => 'Kept', 'tags' => [], 'content' => ['type' => 'link', 'url' => 'https://example.com/kept']],
            ],
            'lists' => [
                ['id' => 'a', 'name' => 'Parent', 'type' => 'manual', 'parentId' => null],
                ['id' => 'b', 'name' => 'Child', 'type' => 'manual', 'parentId' => 'a'],
                ['id' => 's', 'name' => 'Smart', 'type' => 'smart', 'parentId' => null],
            ],
        ]);
        $this->upload('export.json', $export);
        $item = $this->item('kept');
        $this->assertSame('My own words', $item->note);
        $this->upload('export.json', $export);
        $this->assertSame('My own words', $item->refresh()->note);
        $this->assertSame(['archived', 1700000000], [$item->status->value, $item->added_at->timestamp]);
        $this->assertSame(['Parent/Child'], $item->readingLists->pluck('name')->all());
        $this->assertSame(1, app(ImportStatus::class)->current()['counts']['noLink']);
    }

    /**
     * @since 0.23.0
     */
    public function test_readwise_reader_csv(): void
    {
        $this->upload('reader.csv', "Title,URL,ID,Document tags,Saved date,Reading progress,Location,Seen\n"
            ."One,https://example.com/one,1,\"['a', \"\"it's\"\", 'peanut, butter']\",2025-01-20 22:13:02+00:00,,shortlist,\n"
            ."Two,https://example.com/two,2,,,,later,\n"
            ."Mail,mailto:reader-forwarded-email/abc,3,,,,feed,\n");
        $this->post('/import/columns', ['columns' => ['url' => '1', 'title' => '0', 'tags' => '3', 'folder' => '6', 'date' => '4']])->assertSessionHasNoErrors();

        $one = $this->item('one');
        $this->assertEqualsCanonicalizing(['a', "it's", 'peanut butter'], $one->tags->pluck('name')->all());
        $this->assertSame(['Shortlist'], $one->readingLists->pluck('name')->all());
        $this->assertCount(0, $this->item('two')->readingLists);
        $this->assertSame(1, app(ImportStatus::class)->current()['counts']['invalid']);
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
    public function test_an_omnivore_zip_cannot_unpack_past_the_cap(): void
    {
        config(['docket.import.max_unzipped_kb' => 1]);

        $this->upload('export.zip', $this->zip(['metadata_0.json' => '[{"url":"https://example.com/a","title":"'.str_repeat('a', 5000).'"}]']));

        $this->assertSame('failed', app(ImportStatus::class)->current()['state']);
        $this->assertSame(0, Item::query()->count());
    }
}
