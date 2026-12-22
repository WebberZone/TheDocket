<?php

namespace Tests\Feature;

use App\Enums\FetchStatus;
use App\Jobs\Middleware\LimitConcurrentFetches;
use App\Jobs\SavePageCopy;
use App\Models\Item;
use App\Models\User;
use App\Services\ItemSaver;
use App\Services\PageCopies\PageCopies;
use App\Services\Settings;
use App\Services\Usage;
use App\Support\UsageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

    /**
     * @since 0.22.0
     */
    public function test_it_is_made_on_fetch_only_when_turned_on(): void
    {
        $this->fakePage();

        $off = app(ItemSaver::class)->save('https://example.com/off')->item;
        $this->assertNull($off->refresh()->page_copy_at);

        app(Settings::class)->set('page_copy.enabled', true);
        $on = app(ItemSaver::class)->save('https://example.com/on')->item;
        $this->app->terminate();
        $on->refresh();
        $this->assertNotNull($on->page_copy_at, json_encode([$on->fetch_status, $on->fetch_error, $on->page_copy_error, settings('page_copy.enabled')]));

        $on->forceDelete();
        Storage::disk('local')->assertMissing(PageCopies::path($on));
    }

    /**
     * @since 0.22.0
     */
    public function test_a_copy_counts_towards_storage(): void
    {
        $this->fakePage();
        config(['docket.hosted' => true]);
        $this->app->instance(UsageLimits::class, new UsageLimits(mediaBytes: 50));
        $item = Item::factory()->create(['url' => 'https://example.com/post']);

        app(PageCopies::class)->save($item);
        $this->assertStringContainsString('storage', (string) $item->refresh()->page_copy_error);
        Storage::disk('local')->assertMissing(PageCopies::path($item));

        $item->forceFill(['page_copy_bytes' => 50])->save();
        $this->assertSame(0, app(Usage::class)->itemsRemaining());
    }

    /**
     * @since 0.22.0
     */
    public function test_copies_are_limited_and_queued_once_for_an_item(): void
    {
        config(['docket.hosted' => true, 'queue.default' => 'database']);
        $this->app->instance(UsageLimits::class, new UsageLimits(concurrentFetches: 1));
        $item = Item::factory()->create();
        $job = new SavePageCopy($item);

        [$overlap, $limit] = $job->middleware();
        $this->assertInstanceOf(WithoutOverlapping::class, $overlap);
        $this->assertInstanceOf(LimitConcurrentFetches::class, $limit);
        $this->assertGreaterThan($job->timeout, $overlap->expiresAfter);

        SavePageCopy::dispatch($item);
        SavePageCopy::dispatch($item);
        $this->assertSame(1, DB::table('jobs')->count());

        // While one runs, another for the same item does nothing.
        $ran = 0;
        $overlap->handle($job, function () use ($overlap, $item, &$ran): void {
            $ran++;
            $overlap->handle((new SavePageCopy($item))->withFakeQueueInteractions(), function () use (&$ran): void {
                $ran++;
            });
        });
        $this->assertSame(1, $ran);

        // With every slot busy the copy waits, still the only one queued.
        Cache::lock('docket:fetch-slot:0', 60)->get();
        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
        $this->assertSame(1, DB::table('jobs')->count());
        $this->travel(1)->minutes();
        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
        SavePageCopy::dispatch($item);
        $this->assertSame(1, DB::table('jobs')->count());
    }
}
