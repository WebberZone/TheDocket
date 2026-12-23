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
}
