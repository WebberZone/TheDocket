<?php

namespace Tests\Feature\Items;

use App\Enums\FetchStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\UrlNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FetchItemContentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A valid 1×1 PNG, so the stored-image MIME sniffing has real bytes.
     */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private const ARTICLE_URL = 'https://example.com/article';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Item::DISK);
    }

    private function item(array $attributes = []): Item
    {
        $url = $attributes['url'] ?? self::ARTICLE_URL;

        return Item::factory()->create($attributes + [
            'url' => $url,
            'normalized_url' => app(UrlNormaliser::class)->normalise($url),
            'title' => null,
        ]);
    }

    private function fakeArticle(): void
    {
        $png = (string) base64_decode(self::PNG);

        Http::fake([
            self::ARTICLE_URL => Http::response(
                (string) file_get_contents(base_path('tests/Fixtures/article.html')),
                200,
                ['Content-Type' => 'text/html; charset=utf-8']
            ),
            'https://example.com/images/reading-room.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
            'https://cdn.example.com/lead.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
            'https://cdn.example.com/diagram.svg' => Http::response(
                '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
                200,
                ['Content-Type' => 'image/svg+xml']
            ),
        ]);
    }

    public function test_extracts_the_article_and_its_metadata(): void
    {
        $this->fakeArticle();
        $item = $this->item();

        FetchItemContent::dispatchSync($item);
        $item->refresh();

        $this->assertSame(FetchStatus::Fetched, $item->fetch_status);
        $this->assertNull($item->fetch_error);
        $this->assertNotNull($item->fetched_at);
        $this->assertSame(1, $item->fetch_attempts);

        $this->assertSame('Why slow reading matters', $item->title);
        $this->assertSame('The Example Review', $item->site_name);
        $this->assertSame('Jane Writer', $item->author);
        $this->assertSame('A short case for reading fewer things, more carefully.', $item->excerpt);
        $this->assertSame('en-GB', $item->language);
        $this->assertSame('2025-03-14', $item->published_at?->toDateString());
        $this->assertSame('https://cdn.example.com/lead.png', $item->lead_image_url);

        $this->assertStringContainsString('Slow reading is the opposite habit', (string) $item->content_html);
        $this->assertStringContainsString('Slow reading is the opposite habit', (string) $item->content_text);
        $this->assertStringNotContainsString('<p', (string) $item->content_text);

        $this->assertGreaterThan(150, $item->word_count);
        $this->assertSame((int) ceil($item->word_count / 230), $item->reading_time);
    }

    public function test_stored_html_is_sanitised(): void
    {
        $this->fakeArticle();
        $item = $this->item();

        FetchItemContent::dispatchSync($item);
        $html = (string) $item->refresh()->content_html;

        foreach (['<script', '<style', '<iframe', 'onclick', 'onerror', 'javascript:', 'alert(', 'tracking'] as $unsafe) {
            $this->assertStringNotContainsStringIgnoringCase($unsafe, $html, "Stored HTML still contains {$unsafe}");
        }

        // Safe markup survives, with links hardened.
        $this->assertStringContainsString('href="https://www.example.org/further-reading"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('This link should lose its href.', $html);
    }

    public function test_inline_images_are_downloaded_and_rewritten(): void
    {
        $this->fakeArticle();
        $item = $this->item();

        FetchItemContent::dispatchSync($item);
        $item->refresh();

        $filename = hash('sha256', (string) base64_decode(self::PNG)).'.png';
        $path = "items/{$item->id}/{$filename}";

        Storage::disk(Item::DISK)->assertExists($path);
        $this->assertStringContainsString(
            'src="'.route('items.image', ['item' => $item, 'filename' => $filename], false).'"',
            (string) $item->content_html
        );
        $this->assertStringNotContainsString('src="https://example.com/images/reading-room.png"', (string) $item->content_html);

        // The lead image is kept locally too.
        $this->assertSame(hash('sha256', (string) base64_decode(self::PNG)).'.png', $item->lead_image_path);

        // SVG is never stored: it could carry scripts and would be served
        // from this origin.
        foreach (Storage::disk(Item::DISK)->files("items/{$item->id}") as $file) {
            $this->assertStringEndsWith('.png', $file);
        }

        // And the stored copy is served to the owner.
        $this->actingAs(User::factory()->create())
            ->get(route('items.image', ['item' => $item, 'filename' => $filename]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_images_are_only_served_to_the_owner_and_only_by_exact_name(): void
    {
        $item = $this->item();
        $filename = hash('sha256', 'x').'.png';
        Storage::disk(Item::DISK)->put("items/{$item->id}/{$filename}", (string) base64_decode(self::PNG));

        $this->get(route('items.image', ['item' => $item, 'filename' => $filename]))->assertRedirect('/login');

        $user = User::factory()->create();
        $this->actingAs($user)->get("/items/{$item->id}/images/".sha1('missing').'.png/view')->assertNotFound();
        $this->actingAs($user)->get("/items/{$item->id}/images/..%2F..%2F.env")->assertNotFound();
    }

    public function test_deleting_an_item_removes_its_stored_images(): void
    {
        $this->fakeArticle();
        $item = $this->item();
        FetchItemContent::dispatchSync($item);

        $this->assertNotEmpty(Storage::disk(Item::DISK)->files("items/{$item->id}"));

        $this->actingAs(User::factory()->create())->delete("/items/{$item->id}")->assertRedirect();

        // Trashed, the files stay; removed for good, they go.
        $this->assertSoftDeleted($item);
        $this->assertNotEmpty(Storage::disk(Item::DISK)->files("items/{$item->id}"));

        $this->delete("/trash/{$item->id}")->assertRedirect();

        $this->assertModelMissing($item);
        Storage::disk(Item::DISK)->assertMissing("items/{$item->id}");
    }

    private function fakeLandingPage(): void
    {
        $sections = '';
        for ($index = 1; $index <= 20; $index++) {
            $sections .= '<section><h2>Plugin solution '.$index.'</h2><a href="/plugins/'.$index.'">'.str_repeat('Useful plugin details for website owners. ', 2).'</a></section>';
        }
        $html = '<!doctype html><html><head><title>WebberZone</title><meta name="description" content="WordPress plugins for publishers"></head><body><main><h1>WebberZone</h1>'.$sections.'</main></body></html>';
        Http::fake([self::ARTICLE_URL => Http::response($html, 200, ['Content-Type' => 'text/html'])]);
    }

    public function test_a_landing_page_cannot_replace_an_existing_article(): void
    {
        $this->fakeLandingPage();
        $saved = $this->item(['content_html' => '<p>Good saved article.</p>', 'content_text' => 'Good saved article.']);
        foreach ([null, now()] as $date) {
            $saved->update(['fetched_at' => $date]);
            FetchItemContent::dispatchSync($saved);
            $this->assertTrue($saved->refresh()->refreshFailed());
            $this->assertSame('Good saved article.', $saved->content_text);
        }
    }
}
