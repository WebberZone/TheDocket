<?php

namespace Tests\Feature\Items;

use App\Enums\FetchStatus;
use App\Enums\ItemStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OrganisingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_archive_unarchive_favourite_and_unfavourite(): void
    {
        $item = Item::factory()->create();

        $this->actingAs($this->user)->from('/')->post("/items/{$item->id}/archive")->assertRedirect('/');
        $this->assertSame(ItemStatus::Archived, $item->refresh()->status);
        $this->assertNotNull($item->archived_at);

        $this->actingAs($this->user)->from('/archive')->delete("/items/{$item->id}/archive")
            ->assertRedirect('/archive')
            ->assertSessionHas('status', 'Moved back to Inbox.');
        $this->assertSame(ItemStatus::Unread, $item->refresh()->status);
        $this->assertNull($item->archived_at);

        $this->actingAs($this->user)->postJson("/items/{$item->id}/favorite")
            ->assertOk()
            ->assertJsonPath('is_favourite', true);
        $this->assertTrue($item->refresh()->is_favourite);

        $this->actingAs($this->user)->deleteJson("/items/{$item->id}/favorite")->assertJsonPath('is_favourite', false);
        $this->assertFalse($item->refresh()->is_favourite);
        $this->assertNull($item->favourited_at);
    }

    public function test_tags_can_be_renamed_merged_and_deleted(): void
    {
        $a = Item::factory()->create();
        $b = Item::factory()->create();
        $a->attachTagNames(['js']);
        $b->attachTagNames(['JavaScript']);

        $js = Tag::query()->where('slug', 'js')->sole();
        $this->actingAs($this->user)->patch("/tags/{$js->id}", ['name' => 'javascript', 'merge' => '1'])->assertRedirect('/tags');

        $this->assertModelMissing($js);
        $merged = Tag::query()->where('slug', 'javascript')->sole();
        $this->assertSame(2, $merged->items()->count());

        $this->actingAs($this->user)->patch("/tags/{$merged->id}", ['name' => 'Web dev']);
        $this->assertSame('Web dev', $merged->refresh()->name);
        $this->assertSame('web-dev', $merged->slug);

        $this->actingAs($this->user)->delete("/tags/{$merged->id}")->assertRedirect('/tags');
        $this->assertSame(0, Tag::query()->count());
        $this->assertSame(2, Item::query()->count());
    }

    public function test_tag_picker_suggests_the_most_used_first(): void
    {
        Tag::idsForNames(['Unused', 'php', 'a_b', 'axb']);
        Item::factory()->create()->attachTagNames(['php']);

        $this->getJson('/tags/suggest')->assertUnauthorized();
        $this->actingAs($this->user)->getJson('/tags/suggest')->assertOk()->assertJsonPath('0.name', 'php')->assertJsonCount(4);
        $this->getJson('/tags/suggest?q=PH')->assertExactJson([['name' => 'php']]);
        $this->getJson('/tags/suggest?q=a_')->assertExactJson([['name' => 'a_b']]);

        // Quick-add starts with the tag of the page it is opened on.
        $page = $this->get(route('items.tagged', Tag::query()->where('name', 'php')->sole()))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="quick-add-tags"[^>]* value="php"/', (string) $page);

        // The tag picker reads its wording from the body, on the reader too.
        foreach (['/unread', route('items.show', Item::query()->firstOrFail())] as $url) {
            $this->get($url)->assertSee('data-tag-remove="Remove :name"', false);
        }
    }

    public function test_bulk_archive_favourite_tag_and_retry(): void
    {
        Queue::fake();
        $items = Item::factory()->count(3)->failed()->create();
        $ids = $items->pluck('id')->take(2)->all();

        foreach (['archive', 'favourite', 'retry'] as $action) {
            $this->actingAs($this->user)->from('/')
                ->post('/items/bulk', ['action' => $action, 'ids' => $ids])
                ->assertRedirect('/')
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($this->user)->post('/items/bulk', ['action' => 'tag', 'ids' => $ids, 'tags' => 'batch, weekend']);

        foreach ($items as $index => $item) {
            $item->refresh();
            $selected = $index < 2;

            $this->assertSame($selected ? ItemStatus::Archived : ItemStatus::Unread, $item->status);
            $this->assertSame($selected, $item->is_favourite);
            $this->assertSame($selected ? FetchStatus::Pending : FetchStatus::Failed, $item->fetch_status);
            $this->assertSame($selected ? ['batch', 'weekend'] : [], $item->tags->pluck('name')->all());
        }

        Queue::assertPushed(FetchItemContent::class, 2);

        $this->actingAs($this->user)->post('/items/bulk', ['action' => 'unarchive', 'ids' => $ids]);
        $this->assertSame(0, Item::query()->archived()->count());

        // "Select all" sends the links of the other pages in one field.
        $this->actingAs($this->user)->post('/items/bulk', ['action' => 'archive', 'ids' => [$ids[0]], 'more' => $items->pluck('id')->implode(',')]);
        $this->assertSame(3, Item::query()->archived()->count());
    }
}
