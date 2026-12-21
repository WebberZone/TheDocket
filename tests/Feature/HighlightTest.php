<?php

namespace Tests\Feature;

use App\Models\Highlight;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    public function test_a_new_note_on_the_same_passage_replaces_the_old_one(): void
    {
        $item = Item::factory()->create();
        $passage = ['quote' => 'cat', 'prefix' => 'The ', 'suffix' => ' sat.'];

        foreach (['First', 'Second', ''] as $note) {
            $this->postJson(route('items.highlights.store', $item), $passage + ['note' => $note])->assertCreated();
        }

        $this->assertSame('Second', Highlight::query()->sole()->note);
        // An import never overwrites what is there.
        $this->assertSame('Second', $item->addHighlight($passage + ['note' => 'Imported'])?->note);
    }

    /**
     * @since 0.22.0
     */
    public function test_half_a_character_in_the_request_is_refused_cleanly(): void
    {
        $item = Item::factory()->create();

        $this->call('POST', route('items.highlights.store', $item), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: '{"quote":"cat","prefix":"\\ud83d"}')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The highlighted passage could not be read.');

        $this->assertSame(0, Highlight::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_invalid_highlights_are_refused(): void
    {
        $item = Item::factory()->create();

        $this->postJson(route('items.highlights.store', $item), ['quote' => ''])->assertUnprocessable();
        $this->postJson(route('items.highlights.store', $item), ['quote' => str_repeat('a', Highlight::MAX_QUOTE + 1)])->assertUnprocessable();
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
        $this->patch(route('items.highlights.update', [$item, $highlight]), ['note' => 'yes'])->assertRedirect();
        $this->assertSame('yes', $highlight->refresh()->note);

        $this->delete(route('items.highlights.destroy', [$item, $highlight]))->assertRedirect();
        $this->assertDatabaseCount('highlights', 0);
    }

    /**
     * @since 0.22.0
     */
    public function test_highlights_survive_the_trash_and_a_lost_article_but_not_removal_for_good(): void
    {
        $item = Item::factory()->create(['content_html' => '<p>x</p>']);
        $item->addHighlight(['quote' => 'x']);

        $item->forceFill(['content_html' => null])->save();
        $this->get(route('items.show', $item))->assertSee('data-quote="x"', false);

        $item->delete();
        $this->assertDatabaseCount('highlights', 1);

        $item->forceDelete();
        $this->assertDatabaseCount('highlights', 0);
    }
}
