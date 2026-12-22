<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ReadingList;
use App\Models\SavedView;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_view_filters_update_dynamically_and_scope_to_inbox(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create(['name' => 'work']);
        $matching = Item::factory()->create(['title' => 'Short inbox link', 'reading_time' => 8]);
        $matching->tags()->attach($tag);
        $tooLong = Item::factory()->create(['title' => 'Long inbox link', 'reading_time' => 12]);
        $tooLong->tags()->attach($tag);
        $archived = Item::factory()->archived()->create(['title' => 'Archived short link', 'reading_time' => 3]);
        $archived->tags()->attach($tag);
        $unknownTime = Item::factory()->create(['title' => 'Unknown time link', 'reading_time' => 0]);
        $unknownTime->tags()->attach($tag);

        $savedView = SavedView::query()->create([
            'name' => 'Work under 10 minutes',
            'filters' => ['state' => 'inbox', 'max_reading_time' => 10, 'tag_ids' => [$tag->id], 'source' => null, 'q' => ''],
            'sort' => 'newest',
        ]);

        $this->actingAs($user)->get(route('saved-views.show', $savedView))
            ->assertOk()
            ->assertSee('Short inbox link')
            ->assertDontSee('Long inbox link')
            ->assertDontSee('Archived short link')
            ->assertDontSee('Unknown time link');

        $newMatch = Item::factory()->create(['title' => 'New short link', 'reading_time' => 5]);
        $newMatch->tags()->attach($tag);

        $this->actingAs($user)->get(route('saved-views.show', $savedView))
            ->assertSee('New short link')
            ->assertSee('Short inbox link');

        $matching->archive();

        $this->actingAs($user)->get(route('saved-views.show', $savedView))
            ->assertDontSee('Short inbox link')
            ->assertSee('New short link');
    }

    public function test_saved_view_can_be_created_edited_and_deleted_without_changing_items(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create(['title' => 'Untouched link', 'reading_time' => 6]);

        $this->actingAs($user)->post(route('saved-views.store'), [
            'name' => 'Quick reads',
            'state' => 'inbox',
            'max_reading_time' => 10,
            'tag_ids' => [],
            'source' => '',
            'sort' => 'longest',
        ])->assertRedirect();

        $savedView = SavedView::query()->firstOrFail();
        $this->assertSame('Quick reads', $savedView->name);
        $this->assertSame('longest', $savedView->sort);
        $this->assertSame('Untouched link', $item->refresh()->title);
        $this->assertSame(6, $item->reading_time);

        $this->actingAs($user)->patch(route('saved-views.update', $savedView), [
            'name' => 'Short inbox reads',
            'state' => 'inbox',
            'max_reading_time' => 5,
            'tag_ids' => [],
            'source' => '',
            'q' => 'matching words',
            'sort' => 'oldest',
        ])->assertRedirect(route('saved-views.show', $savedView));

        $savedView->refresh();
        $this->assertSame('Short inbox reads', $savedView->name);
        $this->assertSame(5, $savedView->filters['max_reading_time']);
        $this->assertSame('matching words', $savedView->filters['q']);
        $this->assertSame('Untouched link', $item->refresh()->title);

        $this->actingAs($user)->delete(route('saved-views.destroy', $savedView))->assertRedirect(route('saved-views.index'));
        $this->assertDatabaseMissing('saved_views', ['id' => $savedView->id]);
        $this->assertDatabaseHas('items', ['id' => $item->id]);
    }

    public function test_saved_view_filters_are_validated(): void
    {
        $this->actingAs(User::factory()->create())->post(route('saved-views.store'), [
            'name' => 'Bad view',
            'state' => 'pinned',
            'max_reading_time' => 0,
            'tag_ids' => [999],
            'source' => 'unknown',
            'sort' => 'random',
        ])->assertSessionHasErrors(['state', 'max_reading_time', 'tag_ids.0', 'source', 'sort']);

        $this->assertDatabaseCount('saved_views', 0);
    }

    public function test_search_terms_reuse_item_search_and_deleted_tags_do_not_break_editing(): void
    {
        $user = User::factory()->create();
        $tag = Tag::factory()->create(['name' => 'temporary']);
        $match = Item::factory()->fetched('A phrase for searching.')->create(['title' => 'Searchable article']);
        $match->tags()->attach($tag);
        Item::factory()->fetched('Different article words.')->create(['title' => 'Other article']);
        $savedView = SavedView::query()->create([
            'name' => 'Searchable inbox',
            'filters' => ['state' => 'inbox', 'max_reading_time' => null, 'tag_ids' => [$tag->id], 'source' => null, 'q' => 'phrase'],
            'sort' => 'newest',
        ]);

        $this->actingAs($user)->get(route('saved-views.show', $savedView))
            ->assertSee('Searchable article')
            ->assertDontSee('Other article');

        Item::factory()->fetched('Only searching.')->create(['title' => 'Outside saved filter'])->tags()->attach($tag);
        Item::factory()->fetched('Only phrase.')->create(['title' => 'Outside refinement'])->tags()->attach($tag);
        $this->get(route('saved-views.show', $savedView).'?q=searching')
            ->assertSee('Searchable article')
            ->assertDontSee('Outside saved filter')
            ->assertDontSee('Outside refinement')
            ->assertViewHas('searchInput', 'searching');

        $tag->delete();
        $this->get(route('saved-views.show', $savedView))
            ->assertSee('The selected tags have been deleted')
            ->assertSee(route('saved-views.edit', $savedView))
            ->assertDontSee('Searchable article');

        $this->actingAs($user)->get(route('saved-views.edit', $savedView))->assertOk()->assertSee('Searchable inbox');
    }

    public function test_saved_view_supports_zero_search_terms_and_relevance_sorting(): void
    {
        $user = User::factory()->create();
        Item::factory()->fetched('The number 0 appears in the body.')->create(['title' => 'Body match']);
        Item::factory()->fetched('An unrelated article.')->create(['title' => '0 in the title']);
        Item::factory()->fetched('No match here.')->create(['title' => 'Unrelated']);
        $savedView = SavedView::query()->create([
            'name' => 'Zero search',
            'filters' => ['state' => 'inbox', 'max_reading_time' => null, 'tag_ids' => [], 'source' => null, 'q' => '0'],
            'sort' => 'relevance',
        ]);

        $this->actingAs($user)->get(route('saved-views.show', $savedView))
            ->assertOk()
            ->assertSeeInOrder(['0 in the title', 'Body match'])
            ->assertDontSee('Unrelated');

        $this->actingAs($user)->get(route('saved-views.show', $savedView).'?sort=')
            ->assertSeeInOrder(['0 in the title', 'Body match']);
    }

    /**
     * "Save this view" carries the page's filters, favorites and lists included.
     *
     * @since 0.23.0
     */
    public function test_a_view_can_be_saved_from_favorites_or_a_list(): void
    {
        $this->actingAs(User::factory()->create());
        $list = ReadingList::query()->create(['name' => 'Kitchen']);
        $listed = Item::factory()->create(['title' => 'Listed favorite', 'is_favourite' => true]);
        $listed->readingLists()->attach($list);
        Item::factory()->create(['title' => 'Loose favorite', 'is_favourite' => true]);

        $this->get('/favourites')->assertSee(e(route('saved-views.index', ['sort' => 'newest', 'state' => 'favourites'])), false);
        $this->get(route('lists.show', $list))->assertSee(e(route('saved-views.index', ['sort' => 'newest', 'state' => 'all', 'list_id' => $list->id])), false);
        $this->get(route('saved-views.index', ['state' => 'all', 'list_id' => $list->id]))
            ->assertViewHas('filters', ['state' => 'all', 'list_id' => $list->id]);

        $this->post(route('saved-views.store'), ['name' => 'Kitchen favorites', 'state' => 'favourites', 'list_id' => $list->id, 'sort' => 'newest'])->assertSessionHasNoErrors();
        $view = SavedView::query()->sole();
        $this->get(route('saved-views.show', $view))->assertSee('Listed favorite')->assertDontSee('Loose favorite');

        $list->delete();
        $this->get(route('saved-views.show', $view))->assertSee('The selected list has been deleted')->assertDontSee('Listed favorite');
    }
}
