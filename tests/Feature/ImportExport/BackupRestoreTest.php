<?php

namespace Tests\Feature\ImportExport;

use App\Enums\Feature;
use App\Enums\ItemSource;
use App\Jobs\BuildExport;
use App\Jobs\FetchItemContent;
use App\Jobs\ImportPocketCsv;
use App\Models\Feed;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Rule;
use App\Models\SavedView;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Services\Digest;
use App\Services\Export\ExportBuilder;
use App\Services\Export\Exports;
use App\Services\Export\ZipWriter;
use App\Services\Features;
use App\Services\Feeds\FeedLimits;
use App\Services\HtmlSanitiser;
use App\Services\Import\JsonArrayReader;
use App\Services\ImportStatus;
use App\Services\InstallationResetter;
use App\Services\Restore\DocketZip;
use App\Services\Settings;
use App\Support\UsageLimits;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * The two exports of a library and the one restore that takes either.
 *
 * @since 0.23.0
 */
class BackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @var list<string> */
    private array $temporary = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake([FetchItemContent::class]);
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        array_map(fn (string $path) => @unlink($path), $this->temporary);
        parent::tearDown();
    }

    private function image(): string
    {
        return (string) base64_decode(self::PNG);
    }

    private function path(string $contents = ''): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'docket');
        file_put_contents($path, $contents);

        return $this->temporary[] = $path;
    }

    private function fillLibrary(): void
    {
        $disk = Storage::disk('local');
        $name = sha1('picture').'.png';
        $article = Item::factory()->create([
            'url' => 'https://example.com/a', 'normalized_url' => 'https://example.com/a', 'title' => 'An article',
            'status' => 'archived', 'archived_at' => '2026-03-01 10:00:00', 'added_at' => '2026-01-01 10:00:00',
            'is_favourite' => true, 'favourited_at' => '2026-02-01 10:00:00', 'read_progress' => 0.5,
            'source' => ItemSource::Feed, 'fetch_status' => 'fetched', 'fetched_at' => '2026-01-01 10:01:00',
        ]);
        $html = '<h2>Heading</h2><p>Words &amp; <a href="https://example.com/x" rel="noopener noreferrer nofollow" target="_blank">a link</a>.</p><img src="/items/'.$article->id.'/images/'.$name.'/view" alt="kept" loading="lazy" />';
        $article->forceFill([
            'content_html' => app(HtmlSanitiser::class)->sanitise($html), 'content_text' => "Heading\nWords & a link.", 'word_count' => 4, 'reading_time' => 1,
            'lead_image_path' => $name, 'remind_on' => '2027-01-05', 'page_copy_at' => '2026-01-02 10:00:00', 'page_copy_bytes' => strlen((string) gzencode('<p>Page</p>')),
        ])->save();
        $disk->put($article->storageDirectory().'/'.$name, $this->image());
        $disk->put($article->storageDirectory().'/page.html.gz', (string) gzencode('<p>Page</p>'));
        $article->attachTagNames(['php']);
        $article->readingLists()->attach(ReadingList::query()->create(['name' => 'Later']));
        $article->addHighlight(['quote' => 'Words', 'note' => 'Why', 'created_at' => '2026-04-01 09:00:00']);

        $pdf = '%PDF-1.4 tiny';
        $url = 'https://pdf.invalid/'.hash('sha256', $pdf);
        $file = Item::factory()->create(['url' => $url, 'normalized_url' => $url, 'title' => 'A file', 'source' => ItemSource::Upload, 'fetch_status' => 'no_article']);
        $file->forceFill(['pdf_bytes' => strlen($pdf), 'pdf_hash' => hash('sha256', $pdf), 'content_html' => null, 'content_text' => null, 'word_count' => 0, 'reading_time' => 0])->save();
        $disk->put($file->storageDirectory().'/document.pdf', $pdf);

        Item::factory()->create([
            'url' => 'https://email.invalid/abc', 'normalized_url' => 'https://email.invalid/abc', 'title' => 'A letter', 'source' => ItemSource::Email,
            'content_html' => '<p>Dear reader</p>', 'content_text' => 'Dear reader', 'word_count' => 2, 'reading_time' => 1, 'fetch_status' => 'fetched',
        ]);

        ReadingList::query()->create(['name' => 'Empty list']);
        Tag::idsForNames(['unused']);
        Rule::query()->create(['field' => 'domain', 'value' => 'example.com', 'tag' => 'auto', 'reading_list_id' => ReadingList::query()->where('name', 'Later')->value('id')]);
        SavedView::query()->create(['name' => 'Short PHP', 'sort' => 'oldest', 'filters' => [
            'state' => 'all', 'max_reading_time' => 5, 'tag_ids' => Tag::idsForNames(['php']), 'source' => 'feed',
            'list_id' => ReadingList::query()->where('name', 'Later')->value('id'), 'q' => 'word',
        ]]);
        Feed::query()->create(['url' => 'https://blog.example.com/feed', 'title' => 'Blog', 'seen' => ['abc']]);
        app(Settings::class)->set('words_per_minute', 300);
        app(Features::class)->set(Feature::Listen, false);
        app(Digest::class)->save('tag', Tag::idsForNames(['php'])[0], false);
    }

    private function emptyLibrary(): void
    {
        // Numbers move on, so restored items do not get their old ones back.
        $next = (int) Item::withTrashed()->max('id') + 7;
        app(InstallationResetter::class)->resetContent();
        Setting::query()->delete();
        Cache::flush();
        Item::factory()->create(['id' => $next])->forceDelete();
    }

    private function everything(): string
    {
        $this->post('/export/everything')->assertSessionHasNoErrors();
        $export = app(Exports::class)->current();
        $this->assertSame('ready', $export['state'] ?? null, (string) ($export['message'] ?? ''));

        return $this->path($this->get('/export/everything')->assertOk()->streamedContent());
    }

    private function restore(string $path, string $name = 'docket.zip'): void
    {
        $this->post('/import', ['file' => new UploadedFile($path, $name, null, null, true)])->assertSessionHasNoErrors();
    }

    /**
     * What an export says, without what naturally differs between libraries.
     *
     * @return array<string, mixed>
     */
    private function contents(string $path): array
    {
        $files = [];

        if (str_starts_with((string) file_get_contents($path, false, null, 0, 2), 'PK')) {
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS));
            $data = json_decode((string) $zip->getFromName('docket.json'), true, flags: JSON_THROW_ON_ERROR);

            foreach ($data['items'] as $item) {
                foreach ($item['files'] as $name) {
                    $files[$item['title'].'/'.$name] = sha1((string) $zip->getFromName("files/{$item['id']}/{$name}"));
                }
            }

            $zip->close();
        } else {
            $data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        }

        unset($data['exported_at']);
        $data['items'] = array_map(function (array $item): array {
            unset($item['id']);
            $item['content_html'] = isset($item['content_html']) ? preg_replace('~/items/\d+/~', '/items/N/', $item['content_html']) : null;

            return $item;
        }, $data['items']);
        ksort($files);

        return $data + ['files' => $files];
    }

    public function test_everything_restored_into_an_empty_library_exports_the_same(): void
    {
        $this->fillLibrary();
        $first = $this->everything();
        $before = $this->contents($first);
        $this->assertCount(3, $before['files']);
        $this->emptyLibrary();

        $this->restore($first);

        $status = app(ImportStatus::class)->current();
        $this->assertSame('finished', $status['state'], (string) $status['message']);
        $this->assertSame(['created' => 3, 'existing' => 0, 'invalid' => 0, 'queued' => 0], $status['counts']);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
        $this->assertSame($before, $this->contents($this->everything()));
        Queue::assertNothingPushed();

        $article = Item::query()->where('title', 'An article')->firstOrFail();
        $this->assertStringContainsString("/items/{$article->id}/images/", (string) $article->content_html);
        $this->get('/items/'.$article->id.'/images/'.$article->lead_image_path.'/view')->assertOk();
        $this->assertSame([null, 0], [Feed::query()->sole()->seen, Feed::query()->sole()->backlog]);
        $this->assertSame(1, Item::query()->search('reader')->count());

        // A second restore changes nothing.
        $this->restore($first);
        $this->assertSame($before, $this->contents($this->everything()));
        $this->assertSame(3, app(ImportStatus::class)->current()['counts']['existing']);
        $this->assertDatabaseCount('rules', 1);
        $this->assertDatabaseCount('highlights', 1);
    }

    public function test_links_only_restored_into_an_empty_library_exports_the_same_and_fetches(): void
    {
        $this->fillLibrary();
        $first = $this->path($this->get('/export/links')->streamedContent());
        $before = $this->contents($first);
        $this->emptyLibrary();

        $this->restore($first, 'docket-links.json');

        $this->assertSame($before, $this->contents($this->path($this->get('/export/links')->streamedContent())));
        Queue::assertPushed(FetchItemContent::class, 1);
        $this->assertFalse(Item::query()->sole()->hasArticle());

        // Everything afterward fills in the text and files that are missing.
        $this->emptyLibrary();
        $this->fillLibrary();
        $zip = $this->everything();
        $this->emptyLibrary();
        $this->restore($first, 'docket-links.json');
        $this->restore($zip);

        $article = Item::query()->where('title', 'An article')->firstOrFail();
        $this->assertStringContainsString("/items/{$article->id}/images/", (string) $article->content_html);
        $this->assertNotNull($article->page_copy_at);
        $this->assertSame(3, Item::query()->count());
    }

    public function test_restoring_into_a_library_with_content_only_adds(): void
    {
        $this->fillLibrary();
        $zip = $this->everything();
        $this->emptyLibrary();
        $mine = Item::factory()->create([
            'url' => 'https://example.com/a', 'normalized_url' => 'https://example.com/a', 'title' => 'My title',
            'content_html' => '<p>My text</p>', 'content_text' => 'My text',
        ]);
        $mine->attachTagNames(['mine']);
        SavedView::query()->create(['name' => 'Short PHP', 'sort' => 'newest', 'filters' => ['state' => 'inbox', 'max_reading_time' => null, 'tag_ids' => [], 'source' => null, 'list_id' => null, 'q' => '']]);
        app(Settings::class)->set('words_per_minute', 111);

        $this->restore($zip);

        $mine->refresh();
        $this->assertSame(['My title', '<p>My text</p>'], [$mine->title, $mine->content_html]);
        $this->assertSame(['mine', 'php'], $mine->tags()->pluck('name')->all());
        $this->assertSame('newest', SavedView::query()->sole()->sort);
        $this->assertSame(111, settings('words_per_minute'));
        $this->assertFalse(app(Features::class)->enabled(Feature::Listen));
        $this->assertSame(3, Item::query()->count());
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function zip(array $entries, ?string $link = null): string
    {
        $path = $this->path();
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        if ($link !== null) {
            $zip->setExternalAttributesName($link, ZipArchive::OPSYS_UNIX, 0120777 << 16);
        }

        $zip->close();

        return $path;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function document(array $items): string
    {
        return (string) json_encode(['format' => 'docket', 'version' => 2, 'items' => $items]);
    }

    /**
     * @return array<string, array{array<string, string>, string|null}>
     */
    public static function refusedZips(): array
    {
        $json = '{"format":"docket","version":2,"items":[{"url":"https://example.com/z"}]}';
        $name = 'files/1/'.str_repeat('a', 40).'.png';

        return [
            'path traversal' => [['docket.json' => $json, '../evil.php' => 'x'], null],
            'traversal below files' => [['docket.json' => $json, 'files/1/../../evil' => 'x'], null],
            'a name Docket never writes' => [['docket.json' => $json, 'files/1/shell.php' => 'x'], null],
            'a symlink' => [['docket.json' => $json, $name => '/etc/passwd'], $name],
            'too many entries' => [['docket.json' => $json, $name => 'x', 'files/1/document.pdf' => 'x', 'files/1/page.html.gz' => 'x'], null],
            'a zip bomb' => [['docket.json' => $json, $name => str_repeat("\0", 20 * 1048576)], null],
            'too large in all' => [['docket.json' => $json, $name => random_bytes(5000)], null],
        ];
    }

    #[DataProvider('refusedZips')]
    public function test_a_hostile_zip_is_refused_whole(array $entries, ?string $link): void
    {
        config(['docket.restore.max_entries' => 3, 'docket.restore.max_total_kb' => 30000]);

        if (isset($entries['files/1/'.str_repeat('a', 40).'.png']) && strlen($entries['files/1/'.str_repeat('a', 40).'.png']) === 5000) {
            config(['docket.restore.max_total_kb' => 4]);
        }

        $path = $this->zip($entries, $link);

        $this->post('/import', ['file' => new UploadedFile($path, 'd.zip', null, null, true)])->assertSessionHasErrors('file');

        $this->assertSame(0, Item::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_hostile_contents_are_cleaned_or_left_out(): void
    {
        $other = Item::factory()->create(['url' => 'https://example.com/other', 'normalized_url' => 'https://example.com/other']);
        $good = sha1('good').'.png';
        $script = sha1('script').'.png';
        $wrong = sha1('wrong').'.jpg';
        $html = '<p onclick="x()">Safe</p><script>alert(1)</script><iframe src="https://evil.test"></iframe><a href="javascript:alert(1)">j</a>'
            .'<img src="https://evil.test/track.gif"><img src="/logout"><img src="//evil.test/p.gif"><img src="/items/'.$other->id.'/images/'.$good.'/view"><img src="data:image/png;base64,AAAA">'
            ."<img src=\"/items/5/images/{$good}/view\"><img src=\"/items/5/images/{$script}/view\">";
        $path = $this->zip([
            'docket.json' => $this->document([
                ['id' => 5, 'url' => 'https://example.com/h', 'title' => 'Hostile', 'content_html' => $html, 'resolved_url' => 'javascript:alert(1)', 'lead_image_url' => 'data:text/html,x', 'files' => [$good, $script, $wrong, 'page.html.gz', '../../x']],
                ['url' => 'file:///etc/passwd'],
                ['placeholder' => 'pdf', 'placeholder_id' => str_repeat('0', 64), 'id' => 6, 'files' => ['document.pdf']],
            ]),
            "files/5/{$good}" => $this->image(),
            "files/5/{$script}" => '<?php echo 1;',
            "files/5/{$wrong}" => $this->image(),
            'files/5/page.html.gz' => (string) gzencode(str_repeat('a', 70 * 1048576), 1),
            // Not the file its name promises.
            'files/6/document.pdf' => '%PDF-1.4 other',
        ]);

        $this->restore($path);

        $item = Item::query()->where('title', 'Hostile')->firstOrFail();
        $this->assertStringContainsString("/items/{$item->id}/images/{$good}/view", (string) $item->content_html);
        $this->assertSame(1, substr_count((string) $item->content_html, ' src='));
        $this->assertDoesNotMatchRegularExpression('/script|onclick|iframe|javascript|logout|evil|data:/i', (string) $item->content_html);
        $this->assertNull($item->resolved_url);
        $this->assertNull($item->lead_image_url);
        $this->assertNull($item->page_copy_at);
        $this->assertSame([$good], array_map('basename', Storage::disk('local')->files($item->storageDirectory())));
        $counts = app(ImportStatus::class)->current()['counts'];
        $this->assertSame([1, 2, 4], [$counts['created'], $counts['invalid'], $counts['filesLeft']]);
    }

    public function test_a_damaged_or_cut_off_zip_is_reported_and_nothing_half_restored(): void
    {
        $this->fillLibrary();
        $bytes = (string) file_get_contents($this->everything());
        $this->emptyLibrary();

        foreach (['cut off' => substr($bytes, 0, intdiv(strlen($bytes), 2)), 'docket.json' => substr_replace($bytes, 'XXXXXXXX', (int) strpos($bytes, 'An article'), 8)] as $label => $damaged) {
            $path = $this->path($damaged);
            $this->post('/import', ['file' => new UploadedFile($path, 'd.zip', null, null, true)]);
            $state = app(ImportStatus::class)->current()['state'] ?? 'refused';
            $this->assertContains($state, ['refused', 'failed'], $label);
            $this->assertSame(0, Item::query()->count(), $label);
        }

        // One damaged file is left out; its article still comes back.
        $path = $this->path(substr_replace($bytes, 'XXXX', (int) strpos($bytes, '%PDF-1.4') + 5, 4));
        $this->restore($path);
        $this->assertSame(2, Item::query()->count());
        $this->assertNotNull(Item::query()->where('title', 'An article')->first()?->page_copy_at);
    }

    public function test_a_file_left_half_written_by_a_cut_off_restore_is_replaced(): void
    {
        $this->fillLibrary();
        $zip = $this->everything();
        $this->emptyLibrary();
        $url = 'https://pdf.invalid/'.hash('sha256', '%PDF-1.4 tiny');
        $item = Item::factory()->create(['url' => $url, 'normalized_url' => $url]);
        $path = $item->storageDirectory().'/document.pdf';
        Storage::disk('local')->put($path, '%PDF-1.');

        $this->restore($zip);

        $this->assertSame('%PDF-1.4 tiny', Storage::disk('local')->get($path));
        $this->assertSame([13, hash('sha256', '%PDF-1.4 tiny')], [$item->refresh()->pdf_bytes, $item->pdf_hash]);
    }

    public function test_an_export_with_long_sections_before_its_links_is_still_recognised(): void
    {
        Tag::idsForNames(array_map(fn (int $i): string => "tag {$i} ".str_repeat('x', 60), range(1, 3000)));
        Item::factory()->create(['url' => 'https://example.com/a', 'normalized_url' => 'https://example.com/a']);
        $links = $this->path($this->get('/export/links')->streamedContent());
        $this->assertGreaterThan(200000, filesize($links));
        $this->emptyLibrary();

        $this->restore($links, 'docket-links.json');

        $this->assertSame([1, 3000], [Item::query()->count(), Tag::query()->count()]);
    }

    public function test_a_full_disk_fails_the_export_cleanly(): void
    {
        $this->fillLibrary();
        $this->app->bind(ZipWriter::class, fn () => new class() extends ZipWriter
        {
            protected function write($handle, string $bytes): void
            {
                throw new RuntimeException('Docket could not write the whole export: the server may be out of disk space.');
            }
        });

        $this->post('/export/everything');

        $this->assertSame('failed', app(Exports::class)->current()['state']);
        $this->assertStringContainsString('disk space', (string) app(Exports::class)->current()['message']);
        $this->assertSame([], Storage::disk('local')->allFiles('exports'));
        $this->get('/export/everything')->assertNotFound();

        $this->app->bind(Exports::class, fn () => new class(app(ExportBuilder::class)) extends Exports
        {
            public function freeSpace(string $path): float
            {
                return 10.0;
            }
        });
        $this->post('/export/everything')->assertSessionHasErrors('export');
    }

    public function test_a_restore_cut_off_part_way_keeps_no_half_link_and_carries_on(): void
    {
        $this->fillLibrary();
        $zip = $this->everything();
        $this->emptyLibrary();

        $this->app->bind(DocketZip::class, fn () => new class() extends DocketZip
        {
            private int $writes = 0;

            protected function write($handle, string $chunk): void
            {
                // The article's files get out; then the disk is full.
                if (++$this->writes > 2) {
                    throw new RuntimeException('Docket could not unpack the export: the server may be out of disk space.');
                }

                parent::write($handle, $chunk);
            }
        });
        $this->restore($zip);
        $this->assertSame('failed', app(ImportStatus::class)->current()['state']);
        $this->app->offsetUnset(DocketZip::class);

        $this->assertSame(1, Item::query()->count());
        $this->assertTrue(Item::query()->firstOrFail()->hasArticle());

        // Cut off after an item's files and text are written, before it is saved.
        Item::query()->get()->each->forceDelete();
        Highlight::creating(fn () => throw new RuntimeException('Killed.'));
        $this->restore($zip);
        $this->assertSame(0, Item::query()->where('title', 'An article')->count());
        $this->assertSame([], array_filter(Storage::disk('local')->allFiles('items'), fn (string $file): bool => str_ends_with($file, 'page.html.gz')));

        Highlight::flushEventListeners();
        $this->restore($zip);
        $this->assertSame(3, Item::query()->count());
        $this->assertTrue(Item::query()->where('title', 'An article')->firstOrFail()->hasArticle());
    }

    public function test_an_export_built_a_step_at_a_time_opens_and_large_offsets_are_read(): void
    {
        $this->fillLibrary();
        $this->app->bind(ZipWriter::class, fn () => new class() extends ZipWriter
        {
            protected int $largeOffset = 1;
        });
        $folder = Storage::disk('local')->path('exports/steps');
        $builder = app(ExportBuilder::class);
        $at = ExportBuilder::start();
        $steps = 0;

        while ($at !== null) {
            $at = $builder->build($folder, $at, microtime(true));
            $this->assertLessThan(30, ++$steps);

            // A killed slice leaves more than its checkpoint says.
            if ($at !== null && is_file($folder.'/library.zip')) {
                file_put_contents($folder.'/library.zip', 'half a file', FILE_APPEND);
            }
        }

        $this->assertGreaterThan(5, $steps);
        $this->assertCount(3, $this->contents($folder.'/library.zip')['files']);
    }

    public function test_a_slice_killed_after_the_zip_stage_resumes_from_the_saved_checkpoint(): void
    {
        $this->fillLibrary();
        $folder = Storage::disk('local')->path('exports/killed');
        $builder = app(ExportBuilder::class);
        $saved = ExportBuilder::start();

        while ($saved['stage'] === 'json') {
            $saved = $builder->build($folder, $saved, microtime(true));
        }

        $this->app->bind(ZipWriter::class, fn () => new class() extends ZipWriter
        {
            public function add(string $name, $source): void
            {
                if (str_starts_with($name, 'files/')) {
                    throw new RuntimeException('Killed.');
                }

                parent::add($name, $source);
            }
        });

        try {
            $builder->build($folder, $saved, microtime(true) + 3600);
            $this->fail('The slice was not cut off.');
        } catch (RuntimeException $e) {
            $this->assertSame('Killed.', $e->getMessage());
        }

        $this->app->offsetUnset(ZipWriter::class);

        // Twice over: a slice can also be killed once the zip is finished.
        foreach ([1, 2] as $run) {
            $this->assertNull($builder->build($folder, $saved, null), "run {$run}");
            $this->assertCount(3, $this->contents($folder.'/library.zip')['files'], "run {$run}");
        }

        $builder->tidy($folder);
        $this->assertSame([$folder.'/library.zip'], glob($folder.'/*'));
    }

    public function test_a_slice_that_fails_after_its_export_was_replaced_leaves_the_new_one_alone(): void
    {
        $this->fillLibrary();
        $exports = app(Exports::class);
        $exports->write(['state' => 'running', 'folder' => 'exports/old', 'checkpoint' => ExportBuilder::start(), 'sequence' => 1, 'attempts' => 0, 'message' => null, 'size' => 0]);
        $this->app->bind(ZipWriter::class, fn () => new class() extends ZipWriter
        {
            public function add(string $name, $source): void
            {
                app(Exports::class)->write(['folder' => 'exports/new'] + app(Exports::class)->current());

                throw new RuntimeException('Too late.');
            }
        });

        app()->call([new BuildExport('exports/old', 1), 'handle']);

        $this->assertSame(['running', 'exports/new'], [$exports->current()['state'], $exports->current()['folder']]);
        $this->assertFalse(Storage::disk('local')->exists('exports/old'));
    }

    public function test_a_queued_slice_that_finds_the_lock_held_comes_back(): void
    {
        Queue::fake([BuildExport::class]);
        app(Exports::class)->write(['state' => 'running', 'folder' => 'exports/held', 'checkpoint' => ExportBuilder::start(), 'sequence' => 1, 'attempts' => 0, 'message' => null, 'size' => 0]);
        Cache::lock(BuildExport::LOCK, 60)->get();
        $job = new BuildExport('exports/held', 1);
        $job->setJob($this->createStub(Job::class));

        app()->call([$job, 'handle']);

        Queue::assertPushed(BuildExport::class, fn (BuildExport $next): bool => $next->sequence === 1 && $next->delay === 30);
    }

    public function test_an_abandoned_command_line_export_is_purged_but_not_one_being_written(): void
    {
        $disk = Storage::disk('local');

        foreach (['cli-old', 'cli-busy'] as $name) {
            $disk->put("exports/{$name}/docket.json", 'x');
            touch($disk->path("exports/{$name}/docket.json"), time() - 3 * 86400);
        }

        $disk->put('exports/cli-busy/library.zip', 'x');
        touch($disk->path('exports/cli-old'), time() - 3 * 86400);

        app(Exports::class)->purge();

        $this->assertSame(['exports/cli-busy'], $disk->directories('exports'));
    }

    public function test_preferences_apply_to_the_links_and_feeds_restored_with_them(): void
    {
        config(['docket.feeds.max' => 1]);
        app(Settings::class)->set('words_per_minute', 300);
        app(Settings::class)->set('feeds.max', 3);
        $words = trim(str_repeat('word ', 1200));
        Item::factory()->create([
            'url' => 'https://example.com/long', 'normalized_url' => 'https://example.com/long', 'fetch_status' => 'fetched',
            'content_html' => "<p>{$words}</p>", 'content_text' => $words, 'word_count' => 1200, 'reading_time' => 4,
        ]);

        foreach ([1, 2, 3] as $n) {
            Feed::query()->create(['url' => "https://blog{$n}.example.com/feed"]);
        }

        $zip = $this->everything();
        $this->emptyLibrary();
        $this->assertSame(1, (int) settings('feeds.max'));

        $this->restore($zip);

        $this->assertSame(4, Item::query()->sole()->reading_time);
        $this->assertSame(3, Feed::query()->count());
    }

    public function test_a_hosted_plans_feed_limit_holds_over_restored_preferences(): void
    {
        app(Settings::class)->set('feeds.max', 3);

        foreach ([1, 2, 3] as $n) {
            Feed::query()->create(['url' => "https://blog{$n}.example.com/feed"]);
        }

        $zip = $this->everything();
        $this->emptyLibrary();
        config(['docket.hosted' => true]);
        $this->app->instance(UsageLimits::class, new UsageLimits(feeds: 2));

        $this->restore($zip);

        $this->assertSame(2, Feed::query()->count());
        $this->assertSame(1, app(ImportStatus::class)->current()['counts']['feedsSkipped']);
    }

    public function test_busy_feeds_are_restored_by_the_next_step(): void
    {
        $this->fillLibrary();
        $zip = $this->everything();
        $this->emptyLibrary();
        $tries = 0;
        $limits = $this->createStub(FeedLimits::class);
        $limits->method('exclusively')->willReturnCallback(function (callable $callback) use (&$tries) {
            return ++$tries === 1 ? throw new LockTimeoutException() : $callback();
        });
        $limits->method('subscriptionRoom')->willReturn(10);
        $this->app->instance(FeedLimits::class, $limits);

        $this->restore($zip);

        $this->assertSame([1, 0, 3], [$tries, Feed::query()->count(), Item::query()->count()]);
        app()->call([new ImportPocketCsv(app(ImportStatus::class)->resumableSequence()), 'handle']);

        $this->assertSame([2, 1, 3], [$tries, Feed::query()->count(), Item::query()->count()]);
        $this->assertSame('finished', app(ImportStatus::class)->current()['state']);
    }

    public function test_one_entry_too_large_to_read_is_left_out_and_counted(): void
    {
        $this->app->bind(JsonArrayReader::class, fn () => new JsonArrayReader(2000));
        $link = fn (string $path, string $title): array => ['url' => "https://example.com/{$path}", 'title' => $title];
        $path = $this->path($this->document([$link('a', 'First'), $link('b', str_repeat('{"[', 1500)), $link('c', 'Third')]));

        $this->restore($path, 'docket.json');

        $this->assertSame(['First', 'Third'], Item::query()->orderBy('url')->pluck('title')->all());
        $this->get('/import')->assertSee('Entries too large to restore, left out: 1.');
    }

    public function test_an_export_past_a_restore_limit_says_so(): void
    {
        $this->fillLibrary();
        config(['docket.restore.max_entries' => 1]);

        $this->post('/export/everything')->assertSessionHasNoErrors();

        $this->assertSame('ready', app(Exports::class)->current()['state']);
        $this->get('/import')->assertSee('Docket will not restore it as it stands: it has too many files.');
    }

    public function test_the_space_check_counts_the_second_copy_of_the_links(): void
    {
        // Random text, so the zip is not refused for how far it unpacks.
        $path = $this->zip(['docket.json' => $this->document([['url' => 'https://example.com/a', 'title' => bin2hex(random_bytes(1572864))]])]);
        $zip = new DocketZip();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not enough disk space');
        $zip->check($path, (20 + 4) * 1048576);
    }

    public function test_a_hosted_docket_never_names_a_command(): void
    {
        config(['docket.hosted' => true]);

        $this->get('/import')->assertSee('contact support')->assertDontSee('php artisan');
    }

    public function test_the_commands_export_and_restore(): void
    {
        $this->fillLibrary();
        $zip = sys_get_temp_dir().'/docket-'.uniqid().'.zip';
        $links = sys_get_temp_dir().'/docket-'.uniqid().'.json';
        array_push($this->temporary, $zip, $links);

        $this->artisan('docket:export', ['path' => $zip])->assertSuccessful();
        $this->artisan('docket:export', ['path' => $links, '--links' => true])->assertSuccessful();
        $this->artisan('docket:export', ['path' => $zip])->assertFailed();
        $this->assertSame(0600, fileperms($zip) & 0777);
        $this->emptyLibrary();
        $this->artisan('docket:import', ['file' => $zip])->assertSuccessful();

        $this->assertSame(3, Item::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('exports'));
    }

    public function test_an_export_is_deleted_after_a_day(): void
    {
        $this->everything();
        $this->travel(25)->hours();
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);

        $this->get('/export/everything')->assertNotFound();
        app(Exports::class)->purge();

        $this->assertNull(app(Exports::class)->current());
        $this->assertSame([], Storage::disk('local')->allFiles('exports'));
    }
}
