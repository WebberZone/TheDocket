<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedViewsTest extends TestCase
{
    use RefreshDatabase;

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
}
