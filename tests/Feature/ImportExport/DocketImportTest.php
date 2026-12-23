<?php

namespace Tests\Feature\ImportExport;

use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\ImportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Importing Docket's own JSON export.
 *
 * @since 0.22.0
 */
class DocketImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake([FetchItemContent::class]);
        config(['queue.default' => 'sync']);
        $this->actingAs(User::factory()->create());
    }

    /**
     * @since 0.22.0
     */
    private function upload(string $contents, string $name = 'links.json'): void
    {
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent($name, $contents)])
            ->assertSessionHasNoErrors();
        // The test client runs after-response work when the request ends.
    }

    /**
     * @since 0.22.0
     */
    public function test_links_already_here_are_not_duplicated_and_a_trashed_one_stays_trashed(): void
    {
        $here = Item::factory()->create(['url' => 'https://example.com/here', 'normalized_url' => 'https://example.com/here']);
        $trashed = Item::factory()->create(['url' => 'https://example.com/trashed', 'normalized_url' => 'https://example.com/trashed']);
        $trashed->delete();

        $this->upload((string) json_encode(['format' => 'docket', 'version' => 1, 'items' => [
            ['url' => 'https://example.com/here', 'status' => 'archived', 'tags' => ['extra']],
            ['url' => 'https://example.com/trashed'],
            ['url' => 'javascript:alert(1)'],
        ]]));

        $this->assertSame(1, Item::query()->count());
        $this->assertSoftDeleted($trashed);
        $this->assertFalse($here->refresh()->isArchived());
        $this->assertSame(['extra'], $here->tags()->pluck('name')->all());
        $this->assertSame(['created' => 0, 'existing' => 2, 'invalid' => 1, 'queued' => 0], app(ImportStatus::class)->current()['counts']);
    }
}
