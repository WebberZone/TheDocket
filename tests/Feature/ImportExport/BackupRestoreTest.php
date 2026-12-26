<?php

namespace Tests\Feature\ImportExport;

use App\Enums\Feature;
use App\Enums\ItemSource;
use App\Jobs\BuildExport;
use App\Jobs\FetchItemContent;
use App\Jobs\RestoreItemImages;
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
use App\Services\Export\AutoExports;
use App\Services\Export\ExportBuilder;
use App\Services\Export\Exports;
use App\Services\Export\ZipWriter;
use App\Services\Features;
use App\Services\HtmlSanitiser;
use App\Services\Import\JsonArrayReader;
use App\Services\ImportResult;
use App\Services\ImportStatus;
use App\Services\InstallationResetter;
use App\Services\Pdfs;
use App\Services\Restore\DocketZip;
use App\Services\SchedulerHeartbeat;
use App\Services\Settings;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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
        Queue::fake([FetchItemContent::class, RestoreItemImages::class]);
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
            // Longer than a restored field is by default.
            'note' => str_repeat('A long thought. ', 400).'The end.',
        ]);
        $html = '<h2>Heading</h2><p>Words &amp; <a href="https://example.com/x" rel="noopener noreferrer nofollow" target="_blank">a link</a>.</p><img src="/items/'.$article->id.'/images/'.$name.'/view" alt="kept" data-docket-original="https://img.example.com/inline.png" loading="lazy" />';
        $article->forceFill([
            'content_html' => app(HtmlSanitiser::class)->sanitise($html), 'content_text' => "Heading\nWords & a link.", 'word_count' => 4, 'reading_time' => 1,
            'lead_image_path' => $name, 'lead_image_url' => 'https://img.example.com/lead.png', 'remind_on' => '2027-01-05', 'reminder_emailed_at' => '2026-01-05 07:00:00', 'page_copy_at' => '2026-01-02 10:00:00', 'page_copy_bytes' => strlen((string) gzencode('<p>Page</p>')),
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
        app(Settings::class)->set('page_copy.automatic', false);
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
        $this->post('/export/full')->assertSessionHasNoErrors();
        $export = app(Exports::class)->current();
        $this->assertSame('ready', $export['state'] ?? null, (string) ($export['message'] ?? ''));

        return $this->path($this->get('/export/full')->assertOk()->streamedContent());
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
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS));
        $this->assertSame(2, $zip->numFiles);
        $data = json_decode((string) $zip->getFromName('settings.json'), true, flags: JSON_THROW_ON_ERROR);
        $data = json_decode((string) $zip->getFromName('links.json'), true, flags: JSON_THROW_ON_ERROR) + $data;
        $zip->close();

        unset($data['exported_at']);
        $data['items'] = array_map(fn (array $item): array => array_diff_key($item, ['id' => true]), $data['items']);

        return $data;
    }

    public function test_everything_restored_into_an_empty_library_exports_the_same(): void
    {
        $this->fillLibrary();
        $first = $this->everything();
        $before = $this->contents($first);
        $this->emptyLibrary();

        $this->restore($first);

        $status = app(ImportStatus::class)->current();
        $this->assertSame('finished', $status['state'], (string) $status['message']);
        $this->assertSame(['created' => 3, 'existing' => 0, 'invalid' => 0, 'queued' => 0, 'imagesQueued' => 1], $status['counts']);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
        $this->assertSame($before, $this->contents($this->everything()));
        Queue::assertNotPushed(FetchItemContent::class);
        Queue::assertPushed(RestoreItemImages::class, 1);

        $article = Item::query()->where('title', 'An article')->firstOrFail();
        $this->assertStringNotContainsString(' src=', (string) $article->content_html);
        $this->assertSame([null, null], [$article->lead_image_path, $article->page_copy_at]);
        $this->assertSame([null, 0], [Feed::query()->sole()->seen, Feed::query()->sole()->backlog]);
        $this->assertSame(1, Item::query()->search('reader')->count());

        // The uploaded PDF says its file is missing, is never fetched, and takes it back.
        $file = Item::query()->where('title', 'A file')->sole();
        $this->assertSame([0, hash('sha256', '%PDF-1.4 tiny')], [$file->pdf_bytes, $file->pdf_hash]);

        // A second restore changes nothing.
        $this->restore($first);
        $this->assertSame($before, $this->contents($this->everything()));
        $this->assertSame(3, app(ImportStatus::class)->current()['counts']['existing']);
        $this->assertDatabaseCount('rules', 1);
        $this->assertDatabaseCount('highlights', 1);

        $this->get(route('items.show', $file))->assertSee('The PDF file is missing')->assertDontSee('Refresh article')->assertDontSee('pdf.invalid');
        $this->post('/pdfs', ['pdf' => UploadedFile::fake()->createWithContent('a.pdf', '%PDF-1.4 tiny')])->assertRedirect(route('items.show', $file));
        $this->assertSame(13, $file->refresh()->pdf_bytes);
        $this->assertSame(3, Item::query()->count());
        Storage::disk('local')->assertExists(Pdfs::path($file));

        // A note written here stays; a missing one comes back whole.
        $article->refresh()->forceFill(['note' => 'Mine'])->save();
        $this->restore($first);
        $this->assertSame('Mine', $article->refresh()->note);
        $article->forceFill(['note' => null])->save();
        $this->restore($first);
        $this->assertStringEndsWith('The end.', (string) $article->refresh()->note);
        $this->assertGreaterThan(4096, mb_strlen((string) $article->note));
    }

    public function test_links_only_restored_into_an_empty_library_exports_the_same_and_fetches(): void
    {
        $this->fillLibrary();
        $first = $this->path($this->get('/export/links')->streamedContent());
        $before = $this->contents($first);
        $this->emptyLibrary();

        $this->restore($first, 'docket-links.zip');

        $this->assertSame($before, $this->contents($this->path($this->get('/export/links')->streamedContent())));
        Queue::assertPushed(FetchItemContent::class, 1);
        $this->assertFalse(Item::query()->sole()->hasArticle());

        // The full library afterward fills in the text that is missing.
        $this->emptyLibrary();
        $this->fillLibrary();
        $zip = $this->everything();
        $this->emptyLibrary();
        $this->restore($first, 'docket-links.zip');
        $this->restore($zip);

        $this->assertTrue(Item::query()->where('title', 'An article')->firstOrFail()->hasArticle());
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
        return (string) json_encode(['format' => 'docket', 'version' => 3, 'items' => $items]);
    }

    public function test_a_hostile_zip_is_refused_whole(): void
    {
        $both = [
            'links.json' => '{"format":"docket","version":3,"items":[{"url":"https://example.com/z"}]}',
            'settings.json' => '{"format":"docket","version":3}',
        ];
        $cases = [
            'path traversal' => [['../evil.php' => 'x', 'settings.json' => '{}'], null, []],
            'a third entry' => [$both + ['files/1/document.pdf' => 'x'], null, []],
            'a symlink' => [['links.json' => '/etc/passwd', 'settings.json' => '{}'], 'links.json', []],
            'a zip bomb' => [['links.json' => str_repeat("\0", 20 * 1048576), 'settings.json' => '{}'], null, []],
            'too large in all' => [$both, null, ['docket.restore.max_total_kb' => 0]],
            'an oversized settings file' => [$both, null, ['docket.restore.max_settings_kb' => 0]],
        ];

        foreach ($cases as $label => [$entries, $link, $limits]) {
            config($limits + ['docket.restore.max_total_kb' => 30000, 'docket.restore.max_settings_kb' => 100]);

            $this->post('/import', ['file' => new UploadedFile($this->zip($entries, $link), 'd.zip', null, null, true)])->assertSessionHasErrors('file');

            $this->assertSame(0, Item::query()->count(), $label);
            $this->assertSame([], Storage::disk('local')->allFiles('imports'), $label);
        }

        // Refused for want of room before anything is unpacked.
        $path = $this->zip(['links.json' => $this->document([['title' => bin2hex(random_bytes(1572864))]]), 'settings.json' => '{}']);
        config(['docket.restore.max_total_kb' => 30000, 'docket.restore.max_settings_kb' => 100]);
        $this->expectExceptionMessage('not enough disk space');
        (new DocketZip())->check($path, (20 + 4) * 1048576);
    }

    public function test_hostile_contents_are_cleaned_or_left_out(): void
    {
        $html = '<p onclick="x()">Safe</p><script>alert(1)</script><iframe src="https://evil.test"></iframe><a href="javascript:alert(1)">j</a>'
            .'<img src="https://evil.test/track.gif"><img src="/logout"><img src="//evil.test/p.gif"><img src="data:image/png;base64,AAAA">'
            .'<img alt="a" data-docket-original="javascript:alert(1)"><img alt="b" data-docket-original="file:///etc/passwd"><img alt="c" data-docket-original="data:text/html,x">';
        $path = $this->zip([
            'links.json' => $this->document([
                ['id' => 5, 'url' => 'https://example.com/h', 'title' => 'Hostile', 'content_html' => $html, 'resolved_url' => 'javascript:alert(1)', 'lead_image_url' => 'data:text/html,x', 'files' => ['../../x']],
                ['url' => 'file:///etc/passwd'],
                ['placeholder' => 'pdf', 'placeholder_id' => '../../x'],
            ]),
            'settings.json' => '{"format":"docket","version":3}',
        ]);

        $this->restore($path);

        $item = Item::query()->sole();
        $this->assertStringContainsString('Safe', (string) $item->content_html);
        $this->assertDoesNotMatchRegularExpression('/script|onclick|iframe|javascript|logout|evil|data:|file:| src=|data-docket/i', (string) $item->content_html);
        $this->assertSame([null, null], [$item->resolved_url, $item->lead_image_url]);
        $this->assertSame([], Storage::disk('local')->files($item->storageDirectory()));
        $this->assertSame(2, app(ImportStatus::class)->current()['counts']['invalid']);
        Queue::assertNotPushed(RestoreItemImages::class);
    }

    public function test_a_damaged_or_cut_off_zip_is_reported_and_nothing_half_restored(): void
    {
        $this->fillLibrary();
        $bytes = (string) file_get_contents($this->everything());
        $this->emptyLibrary();

        foreach (['cut off' => substr($bytes, 0, intdiv(strlen($bytes), 2)), 'links.json' => substr_replace($bytes, 'XXXXXXXX', (int) strpos($bytes, 'An article'), 8)] as $label => $damaged) {
            $path = $this->path($damaged);
            $this->post('/import', ['file' => new UploadedFile($path, 'd.zip', null, null, true)]);
            $state = app(ImportStatus::class)->current()['state'] ?? 'refused';
            $this->assertContains($state, ['refused', 'failed'], $label);
            $this->assertSame(0, Item::query()->count(), $label);
        }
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

        $this->post('/export/full');

        $this->assertSame('failed', app(Exports::class)->current()['state']);
        $this->assertStringContainsString('disk space', (string) app(Exports::class)->current()['message']);
        $this->assertSame([], Storage::disk('local')->allFiles('exports'));
        $this->get('/export/full')->assertNotFound();

        $this->app->bind(Exports::class, fn () => new class(app(ExportBuilder::class)) extends Exports
        {
            public function freeSpace(string $path): float
            {
                return 10.0;
            }
        });
        $this->post('/export/full')->assertSessionHasErrors('export');
    }

    public function test_a_restore_cut_off_part_way_keeps_no_half_link_and_carries_on(): void
    {
        $this->fillLibrary();
        $zip = $this->everything();
        $this->emptyLibrary();

        $this->app->bind(DocketZip::class, fn () => new class() extends DocketZip
        {
            protected function write($handle, string $chunk): void
            {
                throw new RuntimeException('Docket could not unpack the export: the server may be out of disk space.');
            }
        });
        $this->restore($zip);
        $this->assertSame(['failed', 0], [app(ImportStatus::class)->current()['state'], Item::query()->count()]);
        $this->app->offsetUnset(DocketZip::class);

        // Cut off after an item is written, before it is saved.
        Highlight::creating(fn () => throw new RuntimeException('Killed.'));
        $this->restore($zip);
        $this->assertSame(0, Item::query()->where('title', 'An article')->count());

        Highlight::flushEventListeners();
        $this->restore($zip);
        $this->assertSame(3, Item::query()->count());
        $this->assertTrue(Item::query()->where('title', 'An article')->firstOrFail()->hasArticle());
    }

    public function test_an_export_built_a_step_at_a_time_opens_whatever_a_killed_slice_left(): void
    {
        $this->fillLibrary();
        $folder = Storage::disk('local')->path('exports/steps');
        $builder = app(ExportBuilder::class);
        $at = ExportBuilder::start();
        $steps = 0;

        while ($at !== null) {
            $before = $at;
            $at = $builder->build($folder, $at, microtime(true));
            $this->assertLessThan(30, ++$steps);
        }

        // A slice killed once the zip is finished runs again from its checkpoint.
        $this->assertNull($builder->build($folder, $before));
        $this->assertGreaterThan(3, $steps);
        $this->assertCount(3, $this->contents($folder.'/library.zip')['items']);
        $builder->tidy($folder);
        $this->assertSame([$folder.'/library.zip'], glob($folder.'/*'));
    }

    public function test_a_restore_leaves_out_and_names_what_a_hosted_docket_does_not_offer(): void
    {
        $this->fillLibrary();
        Item::query()->where('title', 'An article')->update(['ai_summary' => 'Short']);
        $zip = $this->everything();
        $this->emptyLibrary();
        config(['docket.hosted' => true, 'docket.hosted_features' => []]);

        $this->restore($zip);

        $this->assertSame([0, 0, 0, 3], [Feed::query()->count(), Rule::query()->count(), SavedView::query()->count(), Item::query()->count()]);
        $article = Item::query()->where('title', 'An article')->sole();
        $this->assertSame([null, null], [$article->remind_on, $article->ai_summary]);
        $this->assertNull(Setting::query()->where('key', 'digest')->first());
        $summary = ImportResult::fromArray(app(ImportStatus::class)->current()['counts'])->summary();

        foreach (['Feeds (1)', 'Rules (1)', 'Saved views (1)', 'Reminders (1)', 'AI (1)', 'Daily digest (1)'] as $skipped) {
            $this->assertStringContainsString($skipped, $summary);
        }

        $this->get('/import')->assertSee('contact support')->assertDontSee('php artisan')->assertDontSee('OPML');
    }

    public function test_neither_zip_holds_a_picture_or_a_private_address(): void
    {
        $this->fillLibrary();
        ReadingList::query()->where('name', 'Later')->update(['share_token' => str_repeat('s', 40), 'feed_token' => str_repeat('f', 40)]);
        app(Settings::class)->set('kindle.address', 'secret@kindle.com');

        foreach ([$this->everything(), $this->path($this->get('/export/links')->streamedContent())] as $path) {
            $zip = new ZipArchive();
            $zip->open($path, ZipArchive::RDONLY);
            $names = array_map(fn (int $i): string => (string) $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
            $this->assertSame(['links.json', 'settings.json'], $names);
            $json = $zip->getFromName('links.json').$zip->getFromName('settings.json');
            $this->assertDoesNotMatchRegularExpression('~secret@kindle|s{40}|f{40}|/images/|lead_image_path|page_copy_|screenshot~', $json);
            $zip->close();
        }

        $this->assertSame([], preg_grep('~/cli-~', Storage::disk('local')->directories('exports')));
    }

    public function test_restored_pictures_are_downloaded_again_and_a_failed_one_leaves_the_text(): void
    {
        $article = Item::factory()->create(['url' => 'https://example.com/a', 'normalized_url' => 'https://example.com/a', 'fetch_status' => 'fetched']);
        $article->forceFill([
            'content_html' => '<p>Text</p><img alt="one" data-docket-original="https://img.example.com/one.png" /><img alt="two" data-docket-original="https://img.example.com/gone.png" /><img alt="three" data-docket-original="http://127.0.0.1/private.png" />',
            'content_text' => 'Text', 'word_count' => 1, 'reading_time' => 1, 'lead_image_url' => 'https://img.example.com/lead.png',
        ])->save();
        $zip = $this->everything();
        $this->emptyLibrary();
        $this->restore($zip);
        Http::fake(['https://img.example.com/gone.png' => Http::response('', 404), '*' => Http::response($this->image(), 200, ['Content-Type' => 'image/png'])]);

        app()->call([Queue::pushed(RestoreItemImages::class)->sole(), 'handle']);

        $item = Item::query()->sole();
        $this->assertSame(1, substr_count((string) $item->content_html, ' src="/items/'.$item->id.'/images/'));
        $this->assertStringContainsString('<p>Text</p>', (string) $item->content_html);
        $this->assertStringContainsString('gone.png', (string) $item->content_html);
        $this->assertSame('Text', $item->content_text);
        $this->assertNotNull($item->lead_image_path);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '127.0.0.1'));
    }

    /**
     * @return array<string, array{string, int, string|null}>
     */
    public static function linkedPdfAnswers(): array
    {
        return [
            'the same file' => ['%PDF-1.4 linked', 200, null],
            'a changed file' => ['%PDF-1.4 changed', 200, 'has changed since the export'],
            'a missing file' => ['', 404, 'could not be downloaded again'],
        ];
    }

    #[DataProvider('linkedPdfAnswers')]
    public function test_a_linked_pdf_is_downloaded_again_and_its_text_survives(string $answer, int $status, ?string $error): void
    {
        $pdf = '%PDF-1.4 linked';
        $item = Item::factory()->create(['url' => 'https://example.com/p.pdf', 'normalized_url' => 'https://example.com/p.pdf', 'title' => 'Linked', 'content_html' => '<p>From the PDF</p>', 'content_text' => 'From the PDF', 'fetch_status' => 'fetched']);
        $item->forceFill(['pdf_bytes' => strlen($pdf), 'pdf_hash' => hash('sha256', $pdf), 'pdf_text_hash' => hash('sha256', $pdf)])->save();
        Storage::disk('local')->put($item->storageDirectory().'/document.pdf', $pdf);
        $zip = $this->everything();
        $this->emptyLibrary();

        $this->restore($zip);
        Queue::assertNotPushed(FetchItemContent::class);
        Http::fake(['*' => Http::response($answer, $status)]);
        app()->call([Queue::pushed(RestoreItemImages::class)->sole(), 'handle']);

        $item = Item::query()->sole();
        $this->assertSame($error === null ? strlen($pdf) : 0, $item->pdf_bytes);
        $this->assertSame('<p>From the PDF</p>', $item->content_html);
        $this->assertSame($error !== null, $item->refreshFailed());

        if ($error !== null) {
            $this->get(route('items.show', $item))->assertSee($error)->assertSee('From the PDF');
        }
    }

    public function test_the_commands_export_and_restore(): void
    {
        $this->fillLibrary();
        $zip = sys_get_temp_dir().'/docket-'.uniqid().'.zip';
        $links = sys_get_temp_dir().'/docket-links-'.uniqid().'.zip';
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

    /**
     * @since 0.24.0
     */
    public function test_a_full_export_is_made_each_week_and_the_last_four_are_kept(): void
    {
        app(Features::class)->set(Feature::AutoExports, true);
        config(['queue.default' => 'database']);
        $this->mock(SchedulerHeartbeat::class)->shouldReceive('isHealthy')->andReturnTrue();
        $disk = Storage::disk('local');
        $week = function (): void {
            app(AutoExports::class)->startDue();

            while ($export = app(AutoExports::class)->current()) {
                app()->call([new BuildExport($export['folder'], $export['sequence'], exports: AutoExports::class), 'handle']);
            }

            app(Exports::class)->purge();
        };

        $week();
        $this->assertSame([], $disk->allFiles(AutoExports::KEPT_IN));

        Item::factory()->create(['title' => 'Kept for later']);
        $this->travelTo('2027-01-01 09:00');
        $week();
        $this->travelTo('2027-01-07 09:00');
        $week();
        $this->assertSame(['2027-01-01'], array_column(app(AutoExports::class)->kept(), 'date'));

        foreach (['2027-01-08', '2027-01-15', '2027-01-22', '2027-01-29'] as $date) {
            $this->travelTo($date.' 09:00');
            $week();
        }

        $this->assertSame(['2027-01-29', '2027-01-22', '2027-01-15', '2027-01-08'], array_column(app(AutoExports::class)->kept(), 'date'));
        $this->assertSame([], $disk->allFiles(Exports::ROOT));

        // A worker that stopped before it moved the finished file.
        $this->travelTo('2027-01-30 09:00');
        $disk->put('exports/stopped/library.zip', 'x');
        app(AutoExports::class)->write(['state' => 'ready', 'folder' => 'exports/stopped', 'checkpoint' => null, 'sequence' => 1, 'attempts' => 0, 'message' => null, 'size' => 1]);
        app(AutoExports::class)->startDue();
        $this->assertSame('2027-01-30', app(AutoExports::class)->kept()[0]['date']);
        $disk->delete(app(AutoExports::class)->path('2027-01-30'));
        $disk->copy(app(AutoExports::class)->path('2027-01-29'), app(AutoExports::class)->path('2027-01-08'));

        $this->get('/export/automatic/2027-01-08')->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $path = $this->path($this->get('/export/automatic/2027-01-08')->assertOk()->streamedContent());
        $this->delete('/export/automatic/2027-01-08')->assertRedirect('/import');
        $this->get('/export/automatic/2027-01-08')->assertNotFound();
        Item::query()->forceDelete();
        config(['queue.default' => 'sync']);
        $this->restore($path);
        $this->assertSame('Kept for later', Item::query()->sole()->title);

        app(Features::class)->set(Feature::AutoExports, false);
        $this->travelTo('2027-02-25 09:00');
        app(Exports::class)->purge();
        $this->assertSame(['2027-01-29', '2027-01-22'], array_column(app(AutoExports::class)->kept(), 'date'));
        $this->travelTo('2027-03-15 09:00');
        app(Exports::class)->purge();
        $this->assertSame([], app(AutoExports::class)->kept(), 'They go in time, whatever the switch says.');
    }

    public function test_old_and_abandoned_exports_are_deleted(): void
    {
        $disk = Storage::disk('local');

        foreach (['cli-old', 'cli-busy'] as $name) {
            $disk->put("exports/{$name}/links.json", 'x');
            touch($disk->path("exports/{$name}/links.json"), time() - 3 * 86400);
        }

        $disk->put('exports/cli-busy/library.zip', 'x');
        touch($disk->path('exports/cli-old'), time() - 3 * 86400);
        $this->everything();
        $folder = app(Exports::class)->current()['folder'];
        app(Exports::class)->purge();
        $this->assertEqualsCanonicalizing(['exports/cli-busy', $folder], $disk->directories('exports'));

        $this->travel(25)->hours();
        $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
        $this->get('/export/full')->assertNotFound();
        app(Exports::class)->purge();

        $this->assertNull(app(Exports::class)->current());
        $this->assertSame(['exports/cli-busy'], $disk->directories('exports'));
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

    public function test_a_refresh_while_pictures_download_wins(): void
    {
        $item = Item::factory()->create(['content_html' => '<img data-docket-original="https://img.example.com/one.png" />', 'content_text' => '']);
        Http::fake(function () use ($item) {
            Item::query()->whereKey($item->id)->update(['content_html' => '<p>Newer</p>']);

            return Http::response($this->image(), 200, ['Content-Type' => 'image/png']);
        });

        app()->call([new RestoreItemImages($item), 'handle']);

        $this->assertSame('<p>Newer</p>', $item->refresh()->content_html);
    }

    public function test_an_export_past_a_restore_limit_says_so(): void
    {
        $this->fillLibrary();
        config(['docket.restore.max_total_kb' => 0]);

        $this->post('/export/full')->assertSessionHasNoErrors();

        $this->assertSame('ready', app(Exports::class)->current()['state']);
        $this->get('/import')->assertSee('Docket will not restore it as it stands: it has too much data in all.');
    }

    public function test_one_entry_too_large_to_read_is_left_out_and_counted(): void
    {
        $this->app->bind(JsonArrayReader::class, fn () => new JsonArrayReader(2000));
        $link = fn (string $path, string $title): array => ['url' => "https://example.com/{$path}", 'title' => $title];
        $path = $this->path($this->document([$link('a', 'First'), $link('b', str_repeat('{"[', 1500)), $link('c', 'Third')]));

        $this->restore($path, 'links.json');

        $this->assertSame(['First', 'Third'], Item::query()->orderBy('url')->pluck('title')->all());
        $this->get('/import')->assertSee('Entries too large to restore, left out: 1.');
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
}
