<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Services\GdWebpEncoder;
use App\Services\MediaOptimizer;
use App\Services\ThumbnailService;
use App\Support\UsageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaOptimiserLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_optimising_a_featured_image_at_the_media_limit_keeps_a_thumbnail(): void
    {
        if (! app(GdWebpEncoder::class)->available()) {
            $this->markTestSkipped('GD has no WebP support.');
        }

        config(['docket.hosted' => true]);
        Storage::fake(Item::DISK);
        $disk = Storage::disk(Item::disk());
        $thumbnails = app(ThumbnailService::class);

        $image = imagecreatetruecolor(600, 400);
        for ($x = 0; $x < 600; $x++) {
            for ($y = 0; $y < 400; $y++) {
                imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $filename = hash('sha256', $png).'.png';

        $item = Item::factory()->create(['lead_image_path' => $filename]);
        $disk->put($item->storageDirectory().'/'.$filename, $png);
        $this->assertNotNull($thumbnails->generate($item, $filename));
        $oldThumbnail = $thumbnails->pathFor($item, $filename);
        $mediaId = DB::table('media_images')->insertGetId([
            'item_id' => $item->id, 'filename' => $filename, 'bytes' => strlen($png) + $disk->size($oldThumbnail),
            'thumbnail_bytes' => $disk->size($oldThumbnail), 'is_featured' => true, 'is_inline' => false,
            'is_screenshot' => false, 'saved_at' => time(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Full to the byte before the new files are written.
        app()->instance(UsageLimits::class, new UsageLimits(mediaBytes: strlen($png) + $disk->size($oldThumbnail) + 1));

        $result = app(MediaOptimizer::class)->optimise($mediaId);

        $this->assertSame('converted', $result['status']);
        $newFilename = (string) $item->refresh()->lead_image_path;
        $this->assertStringEndsWith('.webp', $newFilename);
        $disk->assertExists($thumbnails->pathFor($item, $newFilename));
        $disk->assertMissing($oldThumbnail);
    }
}
