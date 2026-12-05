<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Services\GdWebpEncoder;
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

    public function test_optimizer_uses_webp_only_when_the_encoder_returns_a_smaller_valid_image(): void
    {
        $encoder = new FakeWebpEncoder(encoded: (string) base64_decode(self::WEBP));
        $optimizer = new ImageOptimizer($encoder);
        $source = (string) base64_decode(self::PNG).str_repeat('x', 80);
        $this->enableConversion();

        $result = $optimizer->webp($source, 'image/png');

        $this->assertSame((string) base64_decode(self::WEBP), $result);
        $this->assertSame(80, $encoder->quality);
    }

    public function test_optimizer_keeps_original_when_gd_webp_is_unavailable_or_conversion_is_disabled(): void
    {
        $source = (string) base64_decode(self::PNG).str_repeat('x', 80);
        $unavailable = new FakeWebpEncoder(isAvailable: false, encoded: (string) base64_decode(self::WEBP));
        $this->enableConversion();

        $this->assertNull((new ImageOptimizer($unavailable))->webp($source, 'image/png'));
        $this->assertSame(0, $unavailable->quality);

        config(['docket.images.convert_to_webp' => false]);
        Cache::forget(Settings::CACHE_KEY);
        $available = new FakeWebpEncoder(encoded: (string) base64_decode(self::WEBP));

        $this->assertNull((new ImageOptimizer($available))->webp($source, 'image/png'));
        $this->assertSame(0, $available->quality);
    }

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

    public function test_optimizer_falls_back_when_webp_is_larger_or_invalid(): void
    {
        $source = (string) base64_decode(self::PNG).str_repeat('x', 80);
        $this->enableConversion();

        $larger = new FakeWebpEncoder(encoded: str_repeat('x', strlen($source) + 1));
        $invalid = new FakeWebpEncoder(encoded: 'not webp');

        $this->assertNull((new ImageOptimizer($larger))->webp($source, 'image/png'));
        $this->assertNull((new ImageOptimizer($invalid))->webp($source, 'image/png'));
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

    public function test_real_gd_encoder_produces_smaller_webp_when_supported(): void
    {
        $encoder = new GdWebpEncoder();
        if (! $encoder->available()) {
            $this->markTestSkipped('GD WebP support is not installed.');
        }

        $image = imagecreatetruecolor(256, 256);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        mt_srand(42);
        for ($x = 0; $x < 256; $x++) {
            for ($y = 0; $y < 256; $y++) {
                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255), 0));
            }
        }
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);
        $this->enableConversion();

        $webp = (new ImageOptimizer($encoder))->webp($png, 'image/png');

        $this->assertNotNull($webp);
        $this->assertLessThan(strlen($png), strlen($webp));
        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer($webp));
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
