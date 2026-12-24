<?php

namespace Tests\Feature\Items;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    /**
     * @since 0.23.0
     */
    public function test_the_note_migration_keeps_existing_items_searchable(): void
    {
        $migration = require database_path('migrations/2026_12_24_000001_add_note_to_items_table.php');
        $migration->down();
        Item::factory()->create(['title' => 'Saved before notes']);

        $migration->up();

        $this->assertSame(1, Item::query()->search('before')->count());
    }

    public function test_awkward_input_never_breaks_the_query(): void
    {
        Item::factory()->create(['title' => 'C++ for "experts"']);

        foreach (['"', 'AND', 'NOT OR', '*', 'c++', 'experts"', '(', 'title:experts', "'; DROP TABLE items; --"] as $q) {
            $this->actingAs($this->user)->get('/search?q='.urlencode($q))->assertOk();
        }

        $this->assertSame(1, Item::query()->count());
    }

    public function test_the_index_follows_updates_and_deletes(): void
    {
        $item = Item::factory()->create(['title' => 'Before the edit']);

        $item->update(['title' => 'After the edit']);
        $this->actingAs($this->user)->get('/search?q=before')->assertDontSee('After the edit');
        $this->actingAs($this->user)->get('/search?q=after')->assertSee('After the edit');

        // A bulk query-builder write skips model events; the triggers still see it.
        DB::table('items')->where('id', $item->id)->update(['content_text' => 'zeppelin']);
        $this->actingAs($this->user)->get('/search?q=zeppelin')->assertSee('After the edit');

        $item->forceDelete();
        $this->assertSame(0, (int) DB::table('items_fts')->whereRaw('items_fts MATCH ?', ['zeppelin'])->count());
    }
}
