<?php

namespace Tests\Feature;

use App\Jobs\FetchItemContent;
use App\Jobs\Middleware\LimitConcurrentFetches;
use App\Models\Item;
use App\Models\User;
use App\Services\GdWebpEncoder;
use App\Services\ImageLocaliser;
use App\Services\ItemSaver;
use App\Services\PocketImporter;
use App\Services\ThumbnailService;
use App\Services\Usage;
use App\Support\MediaBudget;
use App\Support\UsageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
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

    /**
     * Otherwise delete, save and restore would get past the limit.
     *
     * @since 0.22.0
     */
    public function test_links_in_the_trash_still_count_towards_the_item_limit(): void
    {
        $item = app(ItemSaver::class)->save('https://example.com/first')->item;
        $this->limit(items: 1);
        $this->delete("/items/{$item->id}")->assertRedirect();

        $this->postJson('/api/items', ['url' => 'https://example.com/second'])->assertForbidden();
        $this->assertSame(0, app(Usage::class)->itemsRemaining());

        // Hosted customers can still restore, and emptying makes room.
        $this->post('/trash/restore', ['ids' => [$item->id]])->assertRedirect();
        $this->assertNotSoftDeleted($item);
        $this->delete("/items/{$item->id}")->assertRedirect();
        $this->get('/trash')->assertOk();
        $this->delete('/trash')->assertRedirect();
        $this->postJson('/api/items', ['url' => 'https://example.com/second'])->assertCreated();
    }

    public function test_an_import_stops_adding_at_the_item_limit(): void
    {
        $this->limit(items: 2);
        $path = tempnam(sys_get_temp_dir(), 'docket');
        File::put($path, "url\nhttps://example.com/1\nhttps://example.com/2\nhttps://example.com/3\nhttps://example.com/1\n");

        $result = app(PocketImporter::class)->import($path);
        File::delete($path);

        $this->assertSame([2, 1, 1], [$result->created, $result->limited, $result->existing]);
        $this->assertStringContainsString('1 not imported', $result->summary());
        $this->assertSame(2, Item::query()->count());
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

    public function test_the_hourly_refusal_says_when_to_try_again(): void
    {
        $this->limit(savesPerHour: 1);
        app(ItemSaver::class)->save('https://example.com/1');

        $response = $this->postJson('/api/items', ['url' => 'https://example.com/2'])->assertTooManyRequests();

        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
        $this->assertLessThanOrEqual(3600, (int) $response->headers->get('Retry-After'));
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
        $this->limit(mediaBytes: strlen($png));
        $images = app(ImageLocaliser::class);

        [$filename] = $images->store($item, 'https://example.com/a.png', 10000, 5);
        $this->assertNotNull($filename);
        // The same image again takes no room; another item has none left.
        $this->assertSame($filename, $images->store($item, 'https://example.com/a.png', 10000, 5)[0]);
        $other = Item::factory()->create();
        DB::table('media_images')->insert(['item_id' => $item->id, 'filename' => $filename, 'bytes' => strlen($png), 'saved_at' => time(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull($images->store($other, 'https://example.com/a.png', 10000, 5)[0]);

        $this->post('/items', ['url' => 'https://example.com/2'])->assertSessionHasErrors('url');
        Storage::disk(Item::DISK)->assertExists($item->storageDirectory().'/'.$filename);
    }

    public function test_thumbnails_are_held_to_the_media_limit_too(): void
    {
        if (! app(GdWebpEncoder::class)->available()) {
            $this->markTestSkipped('GD has no WebP support.');
        }

        $item = Item::factory()->create();
        $image = imagecreatetruecolor(600, 400);
        for ($i = 0; $i < 4000; $i++) {
            imagesetpixel($image, random_int(0, 599), random_int(0, 399), random_int(0, 0xFFFFFF));
        }
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $filename = hash('sha256', $png).'.png';
        Storage::disk(Item::DISK)->put($item->storageDirectory().'/'.$filename, $png);
        $thumbnails = app(ThumbnailService::class);

        $this->limit(mediaBytes: strlen($png) + 10);
        $this->assertNull($thumbnails->generate($item, $filename));
        Storage::disk(Item::DISK)->assertMissing($thumbnails->pathFor($item, $filename));

        $this->limit(mediaBytes: strlen($png) * 2);
        $this->assertNotNull($thumbnails->generate($item, $filename));
        Storage::disk(Item::DISK)->assertExists($thumbnails->pathFor($item, $filename));
    }

    public function test_a_job_measures_its_media_use_once_and_counts_what_it_writes(): void
    {
        $measured = 0;
        $budget = new MediaBudget(100, function () use (&$measured): int {
            $measured++;

            return 60;
        });

        $this->assertTrue($budget->fits(40));
        $budget->spend(30);
        $this->assertFalse($budget->fits(11));
        $this->assertTrue($budget->fits(10));
        $this->assertSame(1, $measured);

        $unlimited = new MediaBudget(null, fn (): int => $this->fail('Measured with no limit.'));
        $this->assertTrue($unlimited->fits(PHP_INT_MAX));
        $unlimited->spend(5);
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

    public function test_a_concurrent_fetch_limit_below_one_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new UsageLimits(concurrentFetches: 0);
    }

    public function test_self_hosted_installs_ignore_bound_limits(): void
    {
        config(['docket.hosted' => false]);
        $this->limit(items: 0, mediaBytes: 0, savesPerHour: 0, concurrentFetches: 1);

        $this->postJson('/api/items', ['url' => 'https://example.com/1'])->assertCreated();
        $this->assertCount(1, (new FetchItemContent(Item::query()->sole()))->middleware());
    }

    private function limit(?int $items = null, ?int $mediaBytes = null, ?int $savesPerHour = null, ?int $concurrentFetches = null): void
    {
        app()->instance(UsageLimits::class, new UsageLimits($items, $mediaBytes, $savesPerHour, $concurrentFetches));
    }
}
