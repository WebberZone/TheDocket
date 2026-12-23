<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SQLite FTS5 over title, site name and article text, kept in sync by
 * triggers on the items table.
 */
class SearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_finds_items_by_title_site_and_article_text(): void
    {
        Item::factory()->create(['title' => 'Gardening for beginners']);
        Item::factory()->fetched('Sourdough needs patience and a warm kitchen.')->create(['title' => 'Bread notes']);
        Item::factory()->create(['title' => 'Unrelated', 'site_name' => 'The Allotment Gazette']);

        $this->actingAs($this->user)->get('/search?q=gardening')->assertSee('Gardening for beginners')->assertDontSee('Bread notes');
        $this->actingAs($this->user)->get('/search?q=sourdough')->assertSee('Bread notes')->assertDontSee('Gardening');
        $this->actingAs($this->user)->get('/search?q=allotment')->assertSee('Unrelated');
    }

    public function test_awkward_input_never_breaks_the_query(): void
    {
        Item::factory()->create(['title' => 'C++ for "experts"']);

        foreach (['"', 'AND', 'NOT OR', '*', 'c++', 'experts"', '(', 'title:experts', "'; DROP TABLE items; --"] as $q) {
            $this->actingAs($this->user)->get('/search?q='.urlencode($q))->assertOk();
        }

        $this->assertSame(1, Item::query()->count());
    }
}
