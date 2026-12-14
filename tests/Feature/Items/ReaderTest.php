<?php

namespace Tests\Feature\Items;

use App\Enums\FetchStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reader_shows_the_article_with_its_controls(): void
    {
        $item = Item::factory()->fetched('A quiet paragraph about reading.')->create([
            'title' => 'On reading',
            'url' => 'https://example.com/on-reading',
            'read_progress' => 0.42,
        ]);

        $this->actingAs(User::factory()->create())
            ->get("/items/{$item->id}")
            ->assertOk()
            ->assertSee('On reading')
            ->assertSee('<p>A quiet paragraph about reading.</p>', false)
            ->assertSee('href="https://example.com/on-reading"', false)
            ->assertSee('x-data="reader"', false)
            ->assertSee('data-progress-url="'.route('items.progress', $item).'"', false)
            ->assertSee('data-progress="0.42"', false)
            ->assertSee('Serif')
            ->assertSee('Sepia')
            ->assertSee('Dark')
            ->assertSee('Archive this')
            ->assertSee('<nav aria-label="Primary"', false)
            ->assertSee('<nav aria-label="Mobile primary"', false)
            ->assertSee('aria-label="Toggle navigation menu"', false)
            ->assertSee('aria-current="page"', false);

        $this->assertNotNull($item->refresh()->last_read_at);
    }

    public function test_archived_reader_marks_archive_as_the_current_navigation_item(): void
    {
        $item = Item::factory()->fetched()->archived()->create();

        $this->actingAs(User::factory()->create())
            ->get("/items/{$item->id}")
            ->assertOk()
            ->assertSee('href="'.route('items.archive').'"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_reading_progress_is_saved(): void
    {
        $item = Item::factory()->fetched()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->post("/items/{$item->id}/progress", ['progress' => 0.6789])->assertNoContent();
        $this->assertEqualsWithDelta(0.6789, $item->refresh()->read_progress, 0.0001);

        $this->actingAs($user)->post("/items/{$item->id}/progress", ['progress' => 1.5])->assertSessionHasErrors('progress');
        $this->actingAs($user)->postJson("/items/{$item->id}/progress", ['progress' => 'half'])->assertUnprocessable();
        $this->assertEqualsWithDelta(0.6789, $item->refresh()->read_progress, 0.0001);
    }

    public function test_an_item_without_an_article_offers_the_original_and_a_retry(): void
    {
        $item = Item::factory()->failed('The site responded with HTTP 403.')->create(['url' => 'https://example.com/paywalled']);

        $this->actingAs(User::factory()->create())
            ->get("/items/{$item->id}")
            ->assertOk()
            ->assertSee('The site responded with HTTP 403.')
            ->assertSee('Open the original')
            ->assertSee('Try again');
    }

    public function test_link_only_items_are_explained_without_a_failure_or_retry_message(): void
    {
        $item = Item::factory()->noArticle()->create([
            'title' => 'WebberZone homepage',
            'url' => 'https://webberzone.com/',
        ]);

        $this->actingAs(User::factory()->create())
            ->get('/unread')
            ->assertOk()
            ->assertSee('WebberZone homepage')
            ->assertSee('Link only')
            ->assertDontSee('Could not fetch')
            ->assertDontSee('Try again');

        $this->actingAs(User::factory()->create())
            ->get("/items/{$item->id}")
            ->assertOk()
            ->assertSee('Refresh article')
            ->assertSee('Docket saved this link without an article.')
            ->assertSee('Open the original')
            ->assertDontSee('Try again');
    }

    public function test_a_fetched_article_can_be_refreshed(): void
    {
        Queue::fake();
        $item = Item::factory()->fetched('Saved article copy.')->create();
        $user = User::factory()->create();

        $this->actingAs($user)->get("/items/{$item->id}")->assertSee('Refresh article');
        $this->actingAs($user)->post("/items/{$item->id}/retry")
            ->assertRedirect()
            ->assertSessionHas('status', 'Refresh started. Your saved copy remains available. Check back in about a minute; some sites take longer.');

        $this->assertSame(FetchStatus::Pending, $item->refresh()->fetch_status);
        Queue::assertPushed(FetchItemContent::class);
    }

    public function test_a_refetch_stays_visible_after_the_flash_message_is_gone(): void
    {
        $item = Item::factory()->fetched('Saved article copy.')->create([
            'fetch_status' => FetchStatus::Pending,
        ]);

        $this->actingAs(User::factory()->create())
            ->get("/items/{$item->id}")
            ->assertOk()
            ->assertSee('Reload this page in about a minute to check for the update')
            ->assertSee('Saved article copy.');
    }
}
