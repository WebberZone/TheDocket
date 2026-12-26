<?php

namespace Tests\Feature;

use App\Enums\FetchStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\PageCopies\PageCopies;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Copies of original pages.
 *
 * @since 0.22.0
 */
class PageCopyTest extends TestCase
{
    use RefreshDatabase;

    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
    }

    /**
     * @since 0.22.0
     */
    private function fakePage(): void
    {
        $page = '<!DOCTYPE html><html><head><meta http-equiv="refresh" content="0;url=https://evil.test/"><link rel="stylesheet" href="/a.css"><base href="https://evil.test/"></head>'
            .'<body onload="alert(1)"><script>alert(2)</script><iframe src="https://evil.test/"></iframe><p style="color:red">Café '.str_repeat('words. ', 80).'</p>'
            .'<img src="/pixel.png" srcset="/big.png 2x" onerror="alert(3)"><img src="https://private.example.com/x.png"><a href="javascript:alert(4)">x</a><a href="/next">next</a></body></html>';
        $this->dns->set('private.example.com', '10.0.0.1');

        Http::fake([
            '*/a.css' => Http::response('p{font-weight:bold}</style><script>alert(5)</script>', 200, ['Content-Type' => 'text/css']),
            '*/pixel.png' => Http::response((string) base64_decode(self::PIXEL), 200, ['Content-Type' => 'image/png']),
            '*' => Http::response($page, 200, ['Content-Type' => 'text/html; charset=utf-8']),
        ]);
    }

    /**
     * @since 0.24.0
     */
    public function test_new_pages_are_copied_only_while_that_is_asked_for(): void
    {
        app(Settings::class)->set('page_copy.enabled', true);
        $this->fakePage();

        foreach ([false, true] as $automatic) {
            app(Settings::class)->set('page_copy.automatic', $automatic);
            $item = Item::factory()->create(['url' => 'https://example.com/new-'.(int) $automatic]);
            FetchItemContent::dispatchSync($item);

            $this->assertSame($automatic, $item->refresh()->page_copy_at !== null);
        }
    }

    /**
     * @since 0.22.0
     */
    public function test_a_copy_is_one_inert_file_served_in_a_sandbox(): void
    {
        app(Settings::class)->set('page_copy.enabled', true);
        $this->fakePage();
        $item = Item::factory()->create(['url' => 'https://example.com/post', 'fetch_status' => FetchStatus::Fetched]);

        $this->post(route('items.page.store', $item))->assertRedirect();
        $this->app->terminate();

        $item->refresh();
        $this->assertNotNull($item->page_copy_at);
        $response = $this->get(route('items.page', $item))->assertOk();
        $this->assertStringStartsWith('sandbox;', (string) $response->headers->get('Content-Security-Policy'));
        $html = (string) $response->getContent();

        foreach (['Café', 'font-weight:bold', 'data:image/png;base64,', 'href="https://example.com/next"', 'Content-Security-Policy'] as $kept) {
            $this->assertStringContainsString($kept, $html);
        }

        foreach (['<script>alert(2)', '</style><script>', '<iframe', '<base', 'onload', 'onerror', 'javascript:', 'http-equiv="refresh"', 'srcset', '/a.css', 'private.example.com'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'private.example.com'));
        $this->assertGreaterThan(0, $item->page_copy_bytes);
        $this->get(route('items.show', $item))->assertSee(route('items.page', $item));

        $this->delete(route('items.page.destroy', $item));
        $this->get(route('items.page', $item))->assertNotFound();
        Storage::disk('local')->assertMissing(PageCopies::path($item));
    }
}
