<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\FetchStatus;
use App\Jobs\ExtractPdfText;
use App\Jobs\FetchItemContent;
use App\Jobs\SavePageCopy;
use App\Models\Item;
use App\Models\User;
use App\Services\Exporter;
use App\Services\Features;
use App\Services\ItemSaver;
use App\Services\Pdfs;
use App\Services\Settings;
use App\Support\UsageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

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

    /**
     * @since 0.23.0
     */
    public function test_a_link_saved_while_pdfs_are_off_keeps_the_file_when_fetched_again(): void
    {
        Http::fake(['*' => Http::response(self::PDF, 200, ['Content-Type' => 'application/pdf'])]);
        app(Features::class)->set(Feature::Pdfs, false);
        $item = app(ItemSaver::class)->save('https://example.com/report.pdf')->item->refresh();
        $this->assertSame(0, (int) $item->pdf_bytes);

        app(Features::class)->set(Feature::Pdfs, true);
        $this->get(route('items.show', $item))->assertSee(route('items.retry', $item));
        $this->post(route('items.retry', $item))->assertRedirect();

        $this->assertGreaterThan(0, $item->refresh()->pdf_bytes);
        Storage::disk('local')->assertExists(Pdfs::path($item));
    }

    /**
     * @since 0.22.0
     */
    public function test_a_pdf_that_does_not_fit_is_refused(): void
    {
        config(['docket.hosted' => true]);
        $this->app->instance(UsageLimits::class, new UsageLimits(mediaBytes: 10));

        $this->post('/pdfs', ['pdf' => UploadedFile::fake()->createWithContent('x.pdf', self::PDF)])->assertSessionHasErrors('pdf');

        $this->assertSame(0, Item::withTrashed()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_a_web_page_at_a_pdf_address_keeps_the_page_limit(): void
    {
        app(Settings::class)->set('fetch.max_kb', 1);
        Http::fake(['*' => Http::response('<html><body>'.str_repeat('a', 2048).'</body></html>', 200, ['Content-Type' => 'text/html'])]);

        $item = app(ItemSaver::class)->save('https://example.com/a.pdf')->item->refresh();

        $this->assertSame(FetchStatus::Failed, $item->fetch_status);
        $this->assertSame('The page is larger than the 1 KB limit.', $item->fetch_error);
        $this->assertSame(0, $item->pdf_bytes);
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
     * @since 0.22.0
     */
    public function test_two_uploads_of_one_pdf_at_once_keep_one_item(): void
    {
        Queue::fake();
        $raced = false;
        // The other upload saves first, between the check and the insert.
        Item::creating(function (Item $item) use (&$raced): void {
            if (! $raced) {
                $raced = true;
                DB::table('items')->insert($item->getAttributes() + ['added_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $this->post('/pdfs', ['pdf' => UploadedFile::fake()->createWithContent('a.pdf', self::PDF)])
            ->assertRedirect()->assertSessionHas('status', 'You had already saved that PDF.');

        $this->assertSame(1, Item::query()->count());
    }
}
