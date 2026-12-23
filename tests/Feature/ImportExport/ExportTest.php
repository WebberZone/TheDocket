<?php

namespace Tests\Feature\ImportExport;

use App\Models\Item;
use App\Models\User;
use App\Services\PocketImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_export_imports_back_unchanged(): void
    {
        Queue::fake();
        $item = Item::factory()->archived()->create(['url' => 'https://example.com/round-trip', 'added_at' => Carbon::createFromTimestamp(1650000000)]);
        $item->attachTagNames(['kept']);

        $csv = $this->actingAs(User::factory()->create())->get('/export/csv')->streamedContent();

        Item::query()->delete();

        $path = tempnam(sys_get_temp_dir(), 'export');
        file_put_contents($path, $csv);

        try {
            app(PocketImporter::class)->import($path);
        } finally {
            @unlink($path);
        }

        $restored = Item::query()->sole();
        $this->assertSame('https://example.com/round-trip', $restored->url);
        $this->assertSame(1650000000, $restored->added_at?->getTimestamp());
        $this->assertTrue($restored->isArchived());
        $this->assertSame(['kept'], $restored->tags->pluck('name')->all());
    }
}
