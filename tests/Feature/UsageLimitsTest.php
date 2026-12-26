<?php

namespace Tests\Feature;

use App\Jobs\FetchItemContent;
use App\Jobs\Middleware\LimitConcurrentFetches;
use App\Models\Item;
use App\Models\User;
use App\Services\ImageLocaliser;
use App\Services\ItemSaver;
use App\Services\PageCopies\PageCopies;
use App\Services\Usage;
use App\Support\UsageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UsageLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['docket.hosted' => true]);
        Queue::fake();
        Storage::fake(Item::DISK);
        $this->actingAs(User::factory()->create());
    }

    public function test_the_item_limit_refuses_every_way_of_saving_and_keeps_what_is_there(): void
    {
        app(ItemSaver::class)->save('https://example.com/first');
        $this->limit(items: 1);
        $message = 'limit of 1 saved links';

        $this->post('/items', ['url' => 'https://example.com/web'])->assertSessionHasErrors('url');
        $this->post('/save', ['url' => 'https://example.com/bookmarklet'])->assertForbidden()->assertSee($message);
        $this->post('/share', ['url' => 'https://example.com/share'])->assertSessionHas('error');
        $this->postJson('/api/items', ['url' => 'https://example.com/api'])->assertForbidden()->assertJsonPath('message', fn (string $text): bool => str_contains($text, $message));

        // Saving what is already there adds nothing, so it still works.
        $this->postJson('/api/items', ['url' => 'https://example.com/first'])->assertOk();
        $this->assertSame(['https://example.com/first'], Item::query()->pluck('url')->all());
        $this->get('/export/csv')->assertOk();
        $this->get('/export/links')->assertOk();
    }

    public function test_the_hourly_limit_refuses_new_links_until_the_hour_passes(): void
    {
        $this->limit(savesPerHour: 1);
        app(ItemSaver::class)->save('https://example.com/1');

        $this->postJson('/api/items', ['url' => 'https://example.com/2'])->assertTooManyRequests();
        $this->assertSame(1, Item::query()->count());

        $this->travel(61)->minutes();
        $this->postJson('/api/items', ['url' => 'https://example.com/2'])->assertCreated();
    }

    public function test_checking_and_creating_a_link_happens_under_the_library_lock(): void
    {
        $this->limit(items: 5);
        $heldDuringCreate = null;
        Item::creating(function () use (&$heldDuringCreate): void {
            $other = Cache::lock('docket:save-lock:default', 10);
            $heldDuringCreate = ! $other->get();
        });

        app(ItemSaver::class)->save('https://example.com/1');

        $this->assertTrue($heldDuringCreate);
        $free = Cache::lock('docket:save-lock:default', 10);
        $this->assertTrue($free->get());
        $free->release();
    }

    public function test_full_storage_refuses_a_save_and_stores_no_more_images(): void
    {
        $item = app(ItemSaver::class)->save('https://example.com/1')->item;
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Http::fake(['*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);
        // The database counts towards storage too.
        $this->limit(mediaBytes: array_sum(Usage::measure(DB::connection())['bytes']) + strlen($png));
        $images = app(ImageLocaliser::class);

        [$filename] = $images->store($item, 'https://example.com/a.png', 10000, 5);
        $this->assertNotNull($filename);
        // The same image again takes no room; another item has none left.
        $this->assertSame($filename, $images->store($item, 'https://example.com/a.png', 10000, 5)[0]);
        $other = Item::factory()->create();
        DB::table('media_images')->insert(['item_id' => $item->id, 'filename' => $filename, 'bytes' => strlen($png), 'saved_at' => time(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull($images->store($other, 'https://example.com/a.png', 10000, 5)[0]);

        $this->post('/items', ['url' => 'https://example.com/2'])->assertSessionHasErrors('url');

        // A link accepted before the room ran out keeps no article text.
        $queued = Item::factory()->create(['content_html' => null, 'content_text' => null, 'fetch_status' => 'pending']);
        Http::swap(new Factory());
        Http::fake(['*' => Http::response('<html><body><article><h1>T</h1><p>'.str_repeat('words here ', 100).'</p></article></body></html>', 200, ['Content-Type' => 'text/html'])]);
        app()->call([new FetchItemContent($queued), 'handle']);
        $this->assertStringContainsString('not enough storage', (string) $queued->refresh()->fetch_error);
        $this->assertNull($queued->content_html);
        Storage::disk(Item::DISK)->assertExists($item->storageDirectory().'/'.$filename);
    }

    /**
     * @since 0.24.0
     */
    public function test_the_storage_page_counts_everything_and_makes_room(): void
    {
        config(['docket.hosted' => false]);
        [$large, $small, $trashed] = array_map(fn (string $title): Item => Item::factory()->create(['title' => $title]), ['Large', 'Small', 'Trashed']);
        DB::table('media_images')->insert(['item_id' => $small->id, 'filename' => str_repeat('a', 40).'.png', 'bytes' => 2048, 'saved_at' => time(), 'created_at' => now(), 'updated_at' => now()]);

        foreach ([$large, $trashed] as $item) {
            Storage::disk(Item::DISK)->put(PageCopies::path($item), 'x');
            $item->forceFill(['page_copy_at' => now(), 'page_copy_bytes' => 5 * 1024 ** 2])->save();
        }

        $trashed->delete();
        $used = Usage::measure(DB::connection());
        $this->assertSame([3, 1, 2048, 10 * 1024 ** 2, 0], [$used['links'], $used['trashed'], $used['bytes']['images'], $used['bytes']['copies'], $used['bytes']['pdfs']]);
        $this->assertGreaterThan(0, $used['bytes']['database']);

        $this->get('/storage')->assertOk()->assertSeeInOrder(['Page copies', '10 MB', '1 link in the Trash', 'Delete all page copies', 'Large', '5 MB', 'Small', 'Pictures (2 KB)'])->assertDontSee('Trashed');
        $this->delete('/storage/page-copies')->assertRedirect('/storage')->assertSessionHas('status', '2 page copies deleted.');
        $this->assertSame([0, []], [Usage::measure(DB::connection())['bytes']['copies'], array_filter(Storage::disk(Item::DISK)->allFiles(), fn (string $file): bool => str_ends_with($file, 'page.html.gz'))]);
        $this->assertNull($large->refresh()->page_copy_at);
    }

    public function test_a_fetch_over_the_concurrency_limit_waits_on_the_queue(): void
    {
        $this->limit(concurrentFetches: 1);
        $item = Item::factory()->create();
        $held = Cache::lock('docket:fetch-slot:0', 60);
        $this->assertTrue($held->get());

        $job = new FetchItemContent($item);
        $middleware = $job->middleware();
        $limiter = $middleware[1];
        $this->assertInstanceOf(LimitConcurrentFetches::class, $limiter);
        $limiter->handle($job, fn () => $this->fail('The fetch ran over the limit.'));

        Queue::assertPushed(FetchItemContent::class, fn (FetchItemContent $pushed, ?string $queue): bool => $pushed->delay === 30 && $pushed->connection === 'database');
        Queue::assertPushed(FetchItemContent::class, 1);
        Http::assertNothingSent();
        $this->assertSame(0, $item->refresh()->fetch_attempts);
        $held->release();
    }

    private function limit(?int $items = null, ?int $mediaBytes = null, ?int $savesPerHour = null, ?int $concurrentFetches = null): void
    {
        app()->instance(UsageLimits::class, new UsageLimits($items, $mediaBytes, $savesPerHour, $concurrentFetches));
    }
}
