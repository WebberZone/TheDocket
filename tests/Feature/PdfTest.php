<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\FetchStatus;
use App\Enums\ItemSource;
use App\Jobs\ExtractPdfText;
use App\Jobs\FetchItemContent;
use App\Jobs\SavePageCopy;
use App\Models\Item;
use App\Models\User;
use App\Services\Export\Exports;
use App\Services\Export\PdfZipBuilder;
use App\Services\Export\ZipWriter;
use App\Services\Exporter;
use App\Services\Features;
use App\Services\ItemSaver;
use App\Services\Pdfs;
use App\Services\Settings;
use App\Support\UsageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;
use ZipArchive;

/**
 * PDF files.
 *
 * @since 0.22.0
 */
class PdfTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(Settings::class)->set('page_copy.enabled', true);
        $this->actingAs(User::factory()->create());
    }

    /**
     * @since 0.22.0
     */
    public function test_an_uploaded_pdf_is_kept_once_and_served_without_fetching(): void
    {
        Queue::fake();
        $upload = fn () => $this->post('/pdfs', ['pdf' => UploadedFile::fake()->createWithContent('My paper.pdf', self::PDF)]);

        $upload()->assertSessionHasNoErrors()->assertRedirect();
        $item = Item::query()->sole();
        $this->assertSame('My paper', $item->title);
        $item->archive();
        $upload()->assertRedirect(route('items.show', $item));
        $this->assertSame(1, Item::query()->count());
        $this->assertFalse($item->refresh()->isArchived());

        $response = $this->get(route('items.pdf', $item))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString("default-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertSame(self::PDF, $response->streamedContent());
        $this->get(route('items.show', $item))->assertSee('Open the PDF')->assertDontSee('pdf.invalid')->assertDontSee('Open the original');
        $this->post(route('items.page.store', $item))->assertNotFound();
        Queue::assertNotPushed(FetchItemContent::class);
        Queue::assertNotPushed(SavePageCopy::class);
        Queue::assertPushed(ExtractPdfText::class);

        $item->forceDelete();
        Storage::disk('local')->assertMissing(Pdfs::path($item));

        $this->post('/pdfs', ['pdf' => UploadedFile::fake()->createWithContent('x.pdf', '<html>')])->assertSessionHasErrors('pdf');
    }

    /**
     * @since 0.22.0
     */
    public function test_a_pdf_that_does_not_fit_is_refused(): void
    {
        config(['docket.hosted' => true, 'docket.hosted_features' => ['pdfs']]);
        $this->app->instance(UsageLimits::class, new UsageLimits(mediaBytes: 10));

        $this->post('/pdfs', ['pdf' => UploadedFile::fake()->createWithContent('x.pdf', self::PDF)])->assertSessionHasErrors('pdf');

        $this->assertSame(0, Item::withTrashed()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_the_reserved_addresses_never_leave_docket(): void
    {
        Queue::fake();
        $pdf = Item::factory()->create(['url' => 'https://pdf.invalid/abc', 'normalized_url' => 'https://pdf.invalid/abc', 'title' => 'Paper']);
        $mail = Item::factory()->create(['url' => 'https://email.invalid/def', 'normalized_url' => 'https://email.invalid/def', 'title' => 'Letter', 'content_html' => '<p>x</p>']);
        $pdf->addHighlight(['quote' => 'q']);

        $this->get(route('items.index'))->assertOk()->assertSee('Paper')->assertDontSee('.invalid')->assertDontSee('Original ↗');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('.invalid');
        $this->assertStringNotContainsString('.invalid', (string) $this->get(route('items.highlights.export', $pdf))->streamedContent());

        foreach ([$pdf, $mail] as $item) {
            $array = app(Exporter::class)->itemToArray($item->load(['tags', 'readingLists', 'highlights']));
            $this->assertStringNotContainsString('.invalid', (string) json_encode($array, JSON_UNESCAPED_SLASHES));
        }

        $handle = fopen('php://temp', 'w+b');
        app(Exporter::class)->writeCsv($handle);
        rewind($handle);
        $this->assertStringNotContainsString('.invalid', (string) stream_get_contents($handle));
    }

    /**
     * @since 0.23.0
     */
    public function test_a_pdf_that_cannot_be_written_is_never_counted_as_kept(): void
    {
        $disk = Storage::disk(Item::disk());
        Storage::set(Item::disk(), $full = Mockery::mock($disk)->makePartial());
        $full->shouldReceive('put')->andReturn(false);
        $upload = fn () => $this->post('/pdfs', ['pdf' => UploadedFile::fake()->createWithContent('Paper.pdf', self::PDF)]);

        $upload()->assertSessionHasErrors('pdf');
        $this->assertSame(0, Item::withTrashed()->count());

        $url = 'https://'.Item::PDF_HOST.'/'.hash('sha256', self::PDF);
        $item = Item::factory()->create(['url' => $url, 'normalized_url' => $url, 'source' => ItemSource::Upload, 'pdf_bytes' => 0]);
        $upload()->assertSessionHasErrors('pdf');
        $this->assertTrue($item->refresh()->isMissingPdf());
    }

    /**
     * @since 0.23.0
     */
    public function test_every_pdf_kept_downloads_as_one_zip_made_a_slice_at_a_time(): void
    {
        Queue::fake([ExtractPdfText::class]);
        $this->get(route('media.index'))->assertOk()->assertDontSee('Download PDFs');
        $this->post(route('media.pdfs.start'))->assertNotFound();

        foreach (['Paper.pdf' => self::PDF, 'Paper.PDF' => self::PDF.' 2', '../a:b?.pdf' => self::PDF.' 3'] as $name => $contents) {
            $this->post('/pdfs', ['pdf' => UploadedFile::fake()->createWithContent($name, $contents)])->assertSessionHasNoErrors();
        }

        $binned = Item::query()->latest('id')->firstOrFail();
        $binned->delete();
        $this->app->bind(ZipWriter::class, fn () => new class() extends ZipWriter
        {
            protected int $largeOffset = 1;
        });
        $builder = app(PdfZipBuilder::class);
        $folder = Storage::disk('local')->path('exports/steps');
        $at = $builder->begin();
        $steps = 0;

        while ($at !== null) {
            $at = $builder->build($folder, $at, microtime(true));
            $this->assertLessThan(10, ++$steps);

            // A killed slice leaves more than its checkpoint says.
            if ($at !== null) {
                file_put_contents($folder.'/library.zip', 'half a file', FILE_APPEND);
            }
        }

        $this->assertGreaterThan(1, $steps);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($folder.'/library.zip', ZipArchive::RDONLY | ZipArchive::CHECKCONS));
        $ids = Item::query()->orderBy('id')->pluck('id');
        $this->assertSame(["Paper ({$ids[0]}).pdf", "Paper ({$ids[1]}).pdf"], [$zip->getNameIndex(0), $zip->getNameIndex(1)]);
        $this->assertSame([2, self::PDF.' 2'], [$zip->numFiles, $zip->getFromIndex(1)]);
        $zip->close();
        $this->assertSame('a b (9).pdf', PdfZipBuilder::fileName('../a:b?.pdf', 9));

        // Through the screen: kept beside the library export, and cleaned up with it.
        $this->post('/export/full');
        $this->post(route('media.pdfs.start'))->assertRedirect(route('media.index'));
        app(Exports::class)->purge();
        $this->assertCount(2, array_diff(Storage::disk('local')->directories('exports'), ['exports/steps']));
        $this->get(route('media.index'))->assertSee('2 PDFs')->assertSee('Download your zip');
        Storage::disk(Item::disk())->delete(Pdfs::path(Item::query()->firstOrFail()));
        $this->post(route('media.pdfs.start'));
        $this->get(route('media.index'))->assertSee('1 PDF is not in this zip');
        $this->assertStringStartsWith('PK', $this->get(route('media.pdfs.download'))->assertOk()->streamedContent());

        foreach ([Feature::Media, Feature::Pdfs] as $feature) {
            app(Features::class)->set($feature, false);
            $this->get(route('media.pdfs.download'))->assertNotFound();
            $this->post(route('media.pdfs.start'))->assertNotFound();
            app(Features::class)->set($feature, true);
        }

        auth()->logout();
        $this->get(route('media.pdfs.download'))->assertRedirect(route('login'));

        $this->travel(25)->hours();
        app(Exports::class)->purge();
        $this->assertSame([], Storage::disk('local')->allFiles('exports'));
    }

    /**
     * @since 0.22.0
     */
    public function test_a_saved_pdf_link_keeps_the_file_up_to_the_pdf_limit(): void
    {
        config(['docket.pdf.max_kb' => 8]);
        app(Settings::class)->set('fetch.max_kb', 1);
        Http::fake(['*' => Http::response(self::PDF.str_repeat(' ', 2048), 200, ['Content-Type' => 'application/pdf'])]);

        $item = app(ItemSaver::class)->save('https://example.com/docs/Annual%20report.pdf')->item->refresh();

        $this->assertSame(FetchStatus::NoArticle, $item->fetch_status);
        $this->assertSame('Annual report', $item->title);
        $this->assertGreaterThan(2048, $item->pdf_bytes);
        Storage::disk('local')->assertExists(Pdfs::path($item));
    }
}
