<?php

namespace Tests\Feature;

use App\Exceptions\UnsafeUrlException;
use App\Jobs\CaptureItemScreenshot;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\CloudflareBrowserRun;
use App\Services\EncryptedSetting;
use App\Services\ScreenshotDispatcher;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ScreenshotPreviewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Item::DISK);
        config([
            'docket.screenshots.enabled' => true,
            'docket.screenshots.cloudflare_account_id' => str_repeat('a', 32),
        ]);
        app(EncryptedSetting::class)->set('screenshots.cloudflare_api_token', str_repeat('b', 40));
    }

    public function test_cloudflare_browser_run_requires_an_account_id_and_encrypted_api_token(): void
    {
        $browserRun = app(CloudflareBrowserRun::class);
        $this->assertTrue($browserRun->configured());

        app(Settings::class)->set('screenshots.cloudflare_account_id', '');
        $this->assertFalse($browserRun->configured());

        app(Settings::class)->set('screenshots.cloudflare_account_id', str_repeat('a', 32));
        app(EncryptedSetting::class)->set('screenshots.cloudflare_api_token', null);
        $this->assertFalse($browserRun->configured());
    }

    public function test_cloudflare_screenshot_request_sends_the_saved_url_and_returns_a_bounded_jpeg(): void
    {
        $jpeg = $this->jpeg();
        Http::fake(['api.cloudflare.com/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg'])]);

        $bytes = app(CloudflareBrowserRun::class)->capture('https://example.com/article?private=1');

        $this->assertSame($jpeg, $bytes);
        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.cloudflare.com/client/v4/accounts/'.str_repeat('a', 32).'/browser-run/screenshot?cacheTTL=0'
            && $request->hasHeader('Authorization', 'Bearer '.str_repeat('b', 40))
            && $request['url'] === 'https://example.com/article?private=1'
            && $request['screenshotOptions']['type'] === 'jpeg');
        Http::assertSentCount(1);
    }

    public function test_cloudflare_response_must_be_a_valid_jpeg(): void
    {
        Http::fake(['api.cloudflare.com/*' => Http::response('not an image', 200, ['Content-Type' => 'image/jpeg'])]);

        $this->expectException(RuntimeException::class);
        app(CloudflareBrowserRun::class)->capture('https://example.com/article');
    }

    public function test_cloudflare_request_refuses_private_page_addresses(): void
    {
        $this->dns->set('private.example', '127.0.0.1');

        Http::fake();
        $this->expectException(UnsafeUrlException::class);
        app(CloudflareBrowserRun::class)->capture('https://private.example/');
    }

    public function test_dispatch_is_optional_and_applies_a_per_item_cooldown(): void
    {
        Queue::fake();
        $item = Item::factory()->create();
        $renderer = Mockery::mock(CloudflareBrowserRun::class);
        $renderer->shouldReceive('configured')->andReturn(true);
        $this->app->instance(CloudflareBrowserRun::class, $renderer);
        $dispatcher = app(ScreenshotDispatcher::class);

        $this->assertSame('queued', $dispatcher->dispatch($item));
        $this->assertSame('cooldown', $dispatcher->dispatch($item->refresh()));
        $this->assertSame('pending', $item->refresh()->screenshot_status);
        $this->assertNotNull($item->screenshot_requested_at);
        Queue::assertPushed(CaptureItemScreenshot::class, 1);

        config(['docket.screenshots.enabled' => false]);
        Cache::forget(Settings::CACHE_KEY);
        $this->assertSame('unavailable', $dispatcher->dispatch(Item::factory()->create()));
        Queue::assertPushed(CaptureItemScreenshot::class, 1);
    }

    public function test_capture_stores_a_private_content_addressed_jpeg(): void
    {
        $jpeg = $this->jpeg();
        $item = Item::factory()->create();
        $renderer = Mockery::mock(CloudflareBrowserRun::class);
        $renderer->shouldReceive('configured')->andReturn(true);
        $renderer->shouldReceive('capture')->once()->with($item->url)->andReturn($jpeg);

        (new CaptureItemScreenshot($item))->handle($renderer);

        $filename = hash('sha256', $jpeg).'.jpg';
        $this->assertSame($filename, $item->refresh()->screenshot_path);
        $this->assertSame('ready', $item->screenshot_status);
        Storage::disk(Item::DISK)->assertExists("items/{$item->id}/{$filename}");
    }

    public function test_successful_refresh_replaces_and_removes_the_previous_screenshot(): void
    {
        $old = str_repeat('a', 64).'.jpg';
        $item = Item::factory()->create(['screenshot_path' => $old]);
        Storage::disk(Item::DISK)->put("items/{$item->id}/{$old}", 'old preview');
        $renderer = Mockery::mock(CloudflareBrowserRun::class);
        $renderer->shouldReceive('configured')->andReturn(true);
        $renderer->shouldReceive('capture')->once()->with($item->url)->andReturn($this->jpeg());

        (new CaptureItemScreenshot($item))->handle($renderer);

        Storage::disk(Item::DISK)->assertMissing("items/{$item->id}/{$old}");
        Storage::disk(Item::DISK)->assertExists("items/{$item->id}/{$item->refresh()->screenshot_path}");
    }

    public function test_a_failed_capture_keeps_the_previous_preview(): void
    {
        $item = Item::factory()->create([
            'screenshot_path' => str_repeat('a', 64).'.jpg',
            'screenshot_status' => 'ready',
        ]);
        $renderer = Mockery::mock(CloudflareBrowserRun::class);
        $renderer->shouldReceive('configured')->andReturn(true);
        $renderer->shouldReceive('capture')->andThrow(new RuntimeException('renderer failed'));
        $job = new CaptureItemScreenshot($item);

        try {
            $job->handle($renderer);
        } catch (RuntimeException) {
            $job->failed(new RuntimeException('renderer failed'));
        }

        $this->assertSame(str_repeat('a', 64).'.jpg', $item->refresh()->screenshot_path);
        $this->assertSame('failed', $item->screenshot_status);
    }

    public function test_capture_runs_separately_and_cannot_fail_article_extraction(): void
    {
        $item = Item::factory()->create([
            'url' => 'https://example.com/article',
            'normalized_url' => 'https://example.com/article',
        ]);
        Http::fake([
            $item->url => Http::response(
                '<!doctype html><html><head><title>Saved article</title></head><body><article><p>'.str_repeat('Readable article text. ', 40).'</p></article></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=utf-8']
            ),
        ]);
        $renderer = Mockery::mock(CloudflareBrowserRun::class);
        $renderer->shouldReceive('configured')->andReturn(true);
        $renderer->shouldReceive('capture')->once()->with($item->url)->andThrow(new RuntimeException('renderer failed'));
        $this->app->instance(CloudflareBrowserRun::class, $renderer);

        FetchItemContent::dispatchSync($item);

        $this->assertSame('fetched', $item->refresh()->fetch_status->value);
        $this->assertSame('failed', $item->screenshot_status);
        $this->assertNotNull($item->content_html);
    }

    public function test_owner_can_request_a_capture_and_guests_cannot(): void
    {
        Queue::fake();
        $renderer = Mockery::mock(CloudflareBrowserRun::class);
        $renderer->shouldReceive('configured')->andReturn(true);
        $this->app->instance(CloudflareBrowserRun::class, $renderer);
        $item = Item::factory()->create();

        $this->post("/items/{$item->id}/screenshot")->assertRedirect('/login');

        $this->actingAs(User::factory()->create())
            ->post("/items/{$item->id}/screenshot")
            ->assertRedirect()
            ->assertSessionHas('status', 'Screenshot capture started. Reload this page in a minute to check for it.');

        Queue::assertPushed(CaptureItemScreenshot::class, 1);
    }

    public function test_reader_and_library_show_the_screenshot_ahead_of_the_featured_image(): void
    {
        $item = Item::factory()->fetched()->create([
            'screenshot_path' => str_repeat('c', 64).'.jpg',
            'lead_image_path' => str_repeat('b', 64).'.png',
        ]);
        $user = User::factory()->create();
        $screenshot = "/items/{$item->id}/images/{$item->screenshot_path}/view";
        $featured = "/items/{$item->id}/images/{$item->lead_image_path}/view";

        $this->actingAs($user)->get("/items/{$item->id}")
            ->assertOk()
            ->assertSee('src="'.$screenshot.'"', false)
            ->assertSee('Capture screenshot preview');

        $this->actingAs($user)->get('/unread')
            ->assertOk()
            ->assertSee('src="'.$screenshot.'"', false)
            ->assertDontSee('src="'.$featured.'"', false);
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagejpeg($image, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
