<?php

namespace Tests\Feature\Items;

use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReadingListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_create_and_view_a_list(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/lists', ['name' => 'WordPress'])
            ->assertRedirect();

        $list = ReadingList::query()->sole();

        $this->actingAs($user)->get(route('lists.show', $list))
            ->assertOk()
            ->assertSee('WordPress')
            ->assertSee('Links saved to this list.');

        $this->actingAs($user)->get('/lists')
            ->assertOk()
            ->assertSee('Create list')
            ->assertSee('WordPress');
    }

    public function test_list_creation_uses_an_accessible_dialog_and_attaches_from_the_reader(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->fetched('An article.')->create();

        $this->actingAs($user)->get('/lists')
            ->assertOk()
            ->assertSee('<dialog id="create-list-dialog"', false)
            ->assertSee('aria-labelledby="create-list-title"', false);

        $this->actingAs($user)->get("/items/{$item->id}")
            ->assertOk()
            ->assertSee('data-dialog-open="create-item-list-dialog"', false)
            ->assertSee('<dialog id="create-item-list-dialog"', false);

        $this->actingAs($user)->post('/lists', ['name' => 'WordPress', 'item_id' => $item->id])
            ->assertRedirect(route('items.show', $item));

        $this->assertTrue($item->refresh()->readingLists()->where('name', 'WordPress')->exists());
    }

    public function test_quick_add_is_available_on_both_the_list_and_reader_pages(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create();

        foreach (['/', route('items.show', $item)] as $url) {
            $this->actingAs($user)->get($url)
                ->assertOk()
                ->assertSee('aria-label="Add a link"', false)
                ->assertSee('id="quick-add-url"', false);
        }
    }

    public function test_duplicate_list_names_are_rejected(): void
    {
        $user = User::factory()->create();
        ReadingList::query()->create(['name' => 'WordPress']);

        $this->actingAs($user)
            ->from('/lists')
            ->post('/lists', ['name' => 'WordPress'])
            ->assertRedirect('/lists')
            ->assertSessionHasErrors('name');

        $this->assertSame(1, ReadingList::query()->count());
    }

    public function test_a_new_link_can_be_saved_to_a_list(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $list = ReadingList::query()->create(['name' => 'WordPress']);

        $this->actingAs($user)
            ->from(route('lists.show', $list))
            ->post('/items', ['url' => 'https://example.com/post', 'list_id' => $list->id])
            ->assertRedirect(route('lists.show', $list));

        $item = Item::query()->sole();
        $this->assertTrue($item->readingLists()->whereKey($list->id)->exists());
        Queue::assertPushed(FetchItemContent::class);
    }

    public function test_an_existing_link_can_belong_to_multiple_lists_and_be_removed_from_all(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create();
        $first = ReadingList::query()->create(['name' => 'WordPress']);
        $second = ReadingList::query()->create(['name' => 'Research']);

        $this->actingAs($user)->patch(route('items.update', $item), [
            'lists_submitted' => '1',
            'lists' => [$first->id, $second->id],
        ])->assertRedirect();

        $this->assertCount(2, $item->fresh()->readingLists);

        $this->actingAs($user)->patch(route('items.update', $item), [
            'lists_submitted' => '1',
        ])->assertRedirect();

        $this->assertCount(0, $item->fresh()->readingLists);
    }

    public function test_deleting_a_list_keeps_its_saved_links(): void
    {
        $user = User::factory()->create();
        $list = ReadingList::query()->create(['name' => 'WordPress']);
        $item = Item::factory()->create();
        $item->readingLists()->attach($list);

        $this->actingAs($user)->delete(route('lists.destroy', $list))
            ->assertRedirect('/lists');

        $this->assertDatabaseHas('items', ['id' => $item->id]);
        $this->assertDatabaseMissing('item_reading_list', ['item_id' => $item->id]);
    }

    public function test_list_explanations_render_on_each_navigation_page(): void
    {
        $user = User::factory()->create();
        $pages = [
            ['/unread', 'Links you save appear here and stay until you archive them.'],
            ['/archive', 'Links you have finished with or moved out of your Inbox.'],
            ['/favourites', 'Links you have marked as favourites.'],
            ['/tags', 'Tags are flexible labels such as WordPress or research.'],
            ['/lists', 'Lists collect links around a topic or project.'],
        ];

        foreach ($pages as [$path, $description]) {
            $this->actingAs($user)->get($path)->assertOk()->assertSee($description);
        }
    }
}
