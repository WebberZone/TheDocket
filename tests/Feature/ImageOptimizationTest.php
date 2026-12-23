<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Services\ImageLocaliser;
use App\Services\ImageOptimizer;
use App\Services\Settings;
use App\Services\WebpEncoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeWebpEncoder;
use Tests\TestCase;

class ImageOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private const WEBP = 'UklGRkAAAABXRUJQVlA4WAoAAAAQAAAAAAAAAAAAQUxQSAIAAAAAAFZQOCAYAAAAMAEAnQEqAQABAAFAJiWkAANwAP79NmgA';

    public function test_optimizer_rejects_gifs_malformed_images_and_excessive_dimensions(): void
    {
        $this->enableConversion();
        $encoder = new FakeWebpEncoder(encoded: (string) base64_decode(self::WEBP));
        $optimizer = new ImageOptimizer($encoder);
        $png = (string) base64_decode(self::PNG);
        $tooWide = substr_replace($png, pack('N', 8001), 16, 4).str_repeat('x', 80);

        $this->assertNull($optimizer->webp($png.str_repeat('x', 80), 'image/gif'));
        $this->assertNull($optimizer->webp('not an image', 'image/png'));
        $this->assertNull($optimizer->webp($tooWide, 'image/png'));
        $this->assertSame(0, $encoder->quality);
    }

    public function test_fetch_pipeline_stores_the_converted_bytes_and_uses_the_webp_extension(): void
    {
        Storage::fake('local');
        $this->enableConversion();
        $this->app->instance(WebpEncoder::class, new FakeWebpEncoder(encoded: (string) base64_decode(self::WEBP)));
        Http::fake(['https://example.org/image.png' => Http::response((string) base64_decode(self::PNG).str_repeat('x', 80), 200, ['Content-Type' => 'image/png'])]);

        $item = Item::factory()->create();
        $result = app(ImageLocaliser::class)->store($item, 'https://example.org/image.png', 1024, 5);

        $filename = hash('sha256', (string) base64_decode(self::WEBP)).'.webp';
        $this->assertSame([$filename, strlen((string) base64_decode(self::PNG).str_repeat('x', 80))], $result);
        Storage::disk('local')->assertExists("items/{$item->id}/{$filename}");
        $this->assertSame((string) base64_decode(self::WEBP), Storage::disk('local')->get("items/{$item->id}/{$filename}"));
    }

    protected function enableConversion(): void
    {
        config([
            'docket.images.convert_to_webp' => true,
            'docket.images.webp_quality' => 80,
        ]);
        Cache::forget(Settings::CACHE_KEY);
    }
}
