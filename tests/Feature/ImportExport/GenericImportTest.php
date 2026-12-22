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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Bookmarks HTML files and CSVs with chosen columns. The fixtures are
 * written by hand from each format's documented shape.
 *
 * @since 0.22.0
 */
class GenericImportTest extends TestCase
{
    use RefreshDatabase;

    private const BOOKMARKS = <<<'HTML'
        <!DOCTYPE NETSCAPE-Bookmark-file-1>
        <TITLE>Bookmarks</TITLE>
        <DL><p>
            <DT><H3 ADD_DATE="1700000000">Reading &amp; more</H3>
            <DL><p>
                <DT><H3>PHP</H3>
                <DL><p>
                    <DT><A HREF="https://example.com/nested?a=1&amp;b=2" ADD_DATE="1700000001" TAGS="one,two" ICON="data:image/png;base64,AAAA">Nested &lt;page&gt;</A>
                    <DD>A description
                </DL><p>
                <DT><A HREF='https://example.com/folder'>In a folder</A>
            </DL><p>
            <DT><A HREF="https://example.com/top">Top</A>
            <DT><A HREF="javascript:alert(1)">Bookmarklet</A>
        </DL><p>
        HTML;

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
    private function upload(string $name, string $contents): TestResponse
    {
        return $this->post('/import', ['file' => UploadedFile::fake()->createWithContent($name, $contents)]);
    }

    /**
     * @since 0.22.0
     */
    private function item(string $path): Item
    {
        return Item::query()->where('url', 'like', "%{$path}%")->firstOrFail();
    }

    /**
     * @since 0.22.0
     */
    public function test_bookmarks_keep_folders_tags_and_dates(): void
    {
        $this->upload('bookmarks.html', self::BOOKMARKS)->assertSessionHasNoErrors();

        $this->assertSame(3, Item::query()->count());
        $nested = $this->item('nested');
        $this->assertSame('https://example.com/nested?a=1&b=2', $nested->url);
        $this->assertSame('Nested <page>', $nested->title);
        $this->assertSame(1700000001, $nested->added_at->getTimestamp());
        $this->assertSame(['one', 'two'], $nested->tags()->pluck('name')->all());
        $this->assertSame(['Reading & more/PHP'], $nested->readingLists()->pluck('name')->all());
        $this->assertSame(['Reading & more'], $this->item('folder')->readingLists()->pluck('name')->all());
        $this->assertSame([], $this->item('top')->readingLists()->pluck('name')->all());
    }

    /**
     * @since 0.22.0
     */
    public function test_bookmarks_larger_than_one_read_are_complete(): void
    {
        $links = '';
        for ($i = 0; $i < 900; $i++) {
            $links .= "<DT><A HREF=\"https://example.com/{$i}\" ICON=\"data:,".str_repeat('x', 300)."\">Link {$i}</A>\n";
        }

        $this->upload('big.html', "<!DOCTYPE NETSCAPE-Bookmark-file-1>\n<DL><p>\n{$links}</DL>")->assertSessionHasNoErrors();

        $this->assertSame(900, Item::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_other_html_is_refused(): void
    {
        $this->upload('page.html', '<!DOCTYPE html><p><a href="https://example.com">x</a></p>')->assertSessionHasErrors('file');
    }

    /**
     * @since 0.22.0
     */
    public function test_a_csv_is_imported_through_the_chosen_columns(): void
    {
        $csv = "Name;Address;Labels;Where;When\nFirst;https://example.com/1;a, b;Archive;2026-01-02T03:04:05Z\nSecond;https://example.com/2;['c'];Recipes;1700000000000\n";

        $this->upload('other.csv', $csv)->assertRedirect('/import/columns');
        $this->get('/import/columns')->assertOk()->assertSee('Labels')->assertSee('https://example.com/1');

        $this->post('/import/columns', ['columns' => ['title' => '0']])->assertSessionHasErrors('columns.url');
        $this->post('/import/columns', ['columns' => ['url' => '1', 'title' => '0', 'tags' => '2', 'folder' => '3', 'date' => '4', 'status' => '', 'favourite' => '']])
            ->assertRedirect('/import')
            ->assertSessionHasNoErrors();

        $first = $this->item('/1');
        $this->assertSame('First', $first->title);
        $this->assertTrue($first->isArchived());
        $this->assertSame('2026-01-02T03:04:05+00:00', $first->added_at->toIso8601String());
        $this->assertSame(['a', 'b'], $first->tags()->pluck('name')->all());
        $second = $this->item('/2');
        $this->assertSame(['Recipes'], $second->readingLists()->pluck('name')->all());
        $this->assertSame(['c'], $second->tags()->pluck('name')->all());
        $this->assertSame(1700000000, $second->added_at->getTimestamp());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
        $this->get('/import/columns')->assertRedirect('/import');
    }

    /**
     * @since 0.22.0
     */
    public function test_the_command_guesses_csv_columns(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'docket');
        file_put_contents($path, "URL,Title,Selection,Folder,Timestamp\nhttps://example.com/i,Saved,,Starred,1700000000\n");

        $this->artisan('docket:import', ['file' => $path])->assertSuccessful();

        $this->assertTrue($this->item('/i')->is_favourite);
        unlink($path);
    }

    /**
     * @since 0.22.0
     */
    public function test_only_the_newest_waiting_upload_is_kept(): void
    {
        $disk = Storage::disk('local');

        foreach (['a', 'b', 'c'] as $name) {
            $this->upload("{$name}.csv", "Address\nhttps://example.com/{$name}\n")->assertRedirect('/import/columns');
        }

        $this->assertCount(1, $disk->directories('imports'));
    }

    /**
     * @since 0.22.0
     */
    public function test_an_old_waiting_upload_is_purged_but_not_a_running_import(): void
    {
        $disk = Storage::disk('local');
        $disk->put('imports/old/source', 'x');
        $disk->put('imports/new/source', 'x');
        $disk->put('imports/running/rows.csv', 'x');
        foreach (['imports/old/source', 'imports/running/rows.csv'] as $path) {
            touch($disk->path($path), now()->subHours(25)->getTimestamp());
        }
        app(ImportStatus::class)->start([['path' => 'imports/running/rows.csv', 'offset' => 0, 'columns' => []]]);
        $disk->put('imports/old/source', 'x');
        touch($disk->path('imports/old/source'), now()->subHours(25)->getTimestamp());
        $disk->put('imports/new/source', 'x');

        app(ImportStatus::class)->discardPending(ImportStatus::PENDING_HOURS);

        $this->assertEqualsCanonicalizing(['imports/new/source', 'imports/running/rows.csv'], $disk->allFiles('imports'));

        app(ImportStatus::class)->discardPending();

        $this->assertSame(['imports/running/rows.csv'], $disk->allFiles('imports'));
    }

    /**
     * @since 0.22.0
     */
    public function test_uploads_are_throttled(): void
    {
        foreach (range(1, 10) as $i) {
            $this->upload('a.csv', "Address\nhttps://example.com/a\n")->assertRedirect();
        }

        $this->upload('a.csv', "Address\n")->assertTooManyRequests();
    }

    /**
     * @since 0.22.0
     */
    public function test_only_the_services_default_folders_are_special(): void
    {
        $folders = ['Later', 'New', 'Feed', 'Unread', 'Inbox', 'Unsorted', 'Archive', 'Archived', 'Starred'];
        $csv = "url,folder\n".implode('', array_map(fn (string $folder): string => "https://example.com/{$folder},{$folder}\n", $folders));
        $path = tempnam(sys_get_temp_dir(), 'docket');
        file_put_contents($path, $csv);

        $this->artisan('docket:import', ['file' => $path])->assertSuccessful();

        foreach ($folders as $folder) {
            $item = $this->item("/{$folder}");
            $this->assertSame(in_array($folder, ['Later', 'New', 'Feed'], true) ? [$folder] : [], $item->readingLists()->pluck('name')->all(), $folder);
            $this->assertSame(str_starts_with($folder, 'Archive'), $item->isArchived(), $folder);
            $this->assertSame($folder === 'Starred', $item->is_favourite, $folder);
        }

        unlink($path);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_file_without_a_header_keeps_its_first_link(): void
    {
        $this->upload('links.txt', "\u{FEFF}https://example.com/first\nhttps://example.com/second\n")->assertRedirect('/import/columns');
        $page = $this->get('/import/columns')->assertSee('Column 1');
        $this->assertSame(['url' => 0], $page->viewData('guess'));

        $this->post('/import/columns', ['columns' => ['url' => '0']])->assertSessionHasNoErrors();

        $this->assertSame(2, Item::query()->count());
        $this->assertSame('https://example.com/first', $this->item('/first')->url);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_column_the_file_lacks_is_refused(): void
    {
        $this->upload('two.csv', "Name,Address\nA,https://example.com/a\n")->assertRedirect('/import/columns');

        $this->post('/import/columns', ['columns' => ['url' => '5']])->assertSessionHasErrors('columns.url');
        $this->post('/import/columns', ['columns' => ['url' => '1', 'title' => '2']])->assertSessionHasErrors('columns.url');

        $this->assertNull(app(ImportStatus::class)->current());
    }
}
