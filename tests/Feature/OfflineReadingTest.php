<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The server side of offline reading: the list public/sw.js keeps on the
 * device, the setting that sizes it, and clearing it on logout.
 */
class OfflineReadingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_the_list_needs_a_session(): void
    {
        $this->getJson('/offline/articles')->assertUnauthorized();
    }

    public function test_it_lists_the_newest_unread_articles_with_a_readable_copy(): void
    {
        $older = Item::factory()->fetched('Older article.')->create(['title' => 'Older', 'added_at' => now()->subDays(2)]);
        $newer = Item::factory()->fetched('Newer article.')->create(['title' => 'Newer', 'added_at' => now()->subDay()]);
        Item::factory()->fetched()->archived()->create(['added_at' => now()]);
        Item::factory()->create(['added_at' => now()]);
        Item::factory()->failed()->create(['added_at' => now()]);

        $response = $this->actingAs($this->user)->getJson('/offline/articles');

        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(["/items/{$newer->id}", "/items/{$older->id}"], array_column($response->json('items'), 'url'));
        $this->assertSame("/items/{$newer->id}/offline", $response->json('items.0.fetch_url'));
        $this->assertSame('Newer', $response->json('items.0.title'));
        $this->assertSame($newer->site_name, $response->json('items.0.site'));
        $this->assertSame((int) $newer->reading_time, $response->json('items.0.minutes'));

        $image = route('items.image', ['item' => $newer, 'filename' => str_repeat('a', 40).'.png'], false);
        Item::query()->whereKey($newer->id)->update(['content_html' => '<p>Updated article.</p><img src="'.$image.'">']);
        $updated = $this->getJson('/offline/articles')->assertOk()->assertJsonPath('items.0.images', [$image]);
        $this->assertNotSame($response->json('items.0.version'), $updated->json('items.0.version'));
        $this->assertSame($response->json('items.1.version'), $updated->json('items.1.version'));
    }

    public function test_logging_out_clears_the_offline_copies(): void
    {
        $this->actingAs($this->user)->get('/')->assertSee('data-clears-offline', false);

        $this->actingAs($this->user)->post('/logout')
            ->assertRedirect('/')
            ->assertHeader('Clear-Site-Data', '"storage"');

        $this->assertGuest();
    }
}
