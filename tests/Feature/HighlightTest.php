<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\User;
use App\Services\Features;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Highlights and notes on saved articles.
 *
 * @since 0.22.0
 */
class HighlightTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    /**
     * @since 0.22.0
     */
    public function test_a_highlight_is_kept_with_its_context_and_listed(): void
    {
        $item = Item::factory()->create(['content_html' => '<p>The cat sat.</p>']);

        $this->postJson(route('items.highlights.store', $item), ['quote' => 'cat <b>', 'prefix' => 'The ', 'suffix' => ' sat.', 'note' => 'A note'])
            ->assertCreated()
            ->assertJsonPath('id', 1);
        $this->postJson(route('items.highlights.store', $item), ['quote' => 'cat <b>', 'prefix' => 'The ', 'suffix' => ' sat.'])->assertCreated();

        $highlight = Highlight::query()->sole();
        $this->assertSame(['The ', ' sat.', 'A note'], [$highlight->prefix, $highlight->suffix, $highlight->note]);
        $this->get(route('items.show', $item))->assertOk()->assertSee('cat &lt;b&gt;', false)->assertSee('A note');
    }

    /**
     * @since 0.22.0
     */
    public function test_a_note_is_edited_and_a_highlight_deleted_only_through_its_own_article(): void
    {
        $item = Item::factory()->create();
        $other = Item::factory()->create();
        $highlight = $item->addHighlight(['quote' => 'x']);

        $this->patch(route('items.highlights.update', [$other, $highlight]), ['note' => 'no'])->assertNotFound();
        $this->delete(route('items.highlights.destroy', [$other, $highlight]))->assertNotFound();
        $item->addHighlight(['quote' => 'y', 'note' => 'Ask Priya']);
        $this->patch(route('items.highlights.update', [$item, $highlight]), ['note' => 'About zeppelins'])->assertRedirect();
        $this->assertSame('About zeppelins', $highlight->refresh()->note);

        // Found by search, whether or not Notes (for whole links) is on.
        $found = fn (string $term): array => Item::query()->search($term)->pluck('items.id')->all();
        app(Features::class)->set(Feature::Notes, false);
        $this->assertSame([$item->id], $found('priya zeppelin'));

        $this->delete(route('items.highlights.destroy', [$item, $highlight]))->assertRedirect();
        $this->assertDatabaseCount('highlights', 1);
        $this->assertSame([], $found('zeppelin'));
        $this->assertSame([$item->id], $found('priya'));
    }

    /**
     * @since 0.22.0
     */
    public function test_highlights_survive_the_trash_and_a_lost_article_but_not_removal_for_good(): void
    {
        $item = Item::factory()->create(['content_html' => '<p>x</p>']);
        $item->addHighlight(['quote' => 'x', 'note' => 'zeppelin']);

        $item->forceFill(['content_html' => null])->save();
        $this->get(route('items.show', $item))->assertSee('data-quote="x"', false);

        $item->delete();
        $this->assertDatabaseCount('highlights', 1);

        $item->forceDelete();
        $this->assertDatabaseCount('highlights', 0);
        $this->assertSame(0, DB::table('items_fts')->whereRaw('items_fts MATCH ?', ['zeppelin'])->count());
        DB::statement("INSERT INTO items_fts (items_fts, rank) VALUES ('integrity-check', 1)");
    }
}
