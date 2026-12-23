<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Models\User;
use App\Services\ItemSaver;
use App\Services\PocketImporter;
use App\Services\Trash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Deleting is recoverable until the Trash is emptied.
 *
 * @since 0.22.0
 */
class TrashTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
    }

    /**
     * An item with a stored file, a tag and a list.
     *
     * @since 0.22.0
     */
    private function item(array $attributes = []): Item
    {
        $item = Item::factory()->create($attributes);
        $item->attachTagNames(['keep']);
        $item->readingLists()->attach(ReadingList::query()->firstOrCreate(['name' => 'Later']));
        Storage::disk('local')->put($item->storageDirectory().'/image.png', 'x');

        return $item;
    }

    /**
     * @since 0.22.0
     */
    public function test_deleting_trashes_and_undo_restores_everything(): void
    {
        $item = $this->item(['title' => 'Keep me']);

        $this->actingAs($this->user)->from('/unread')->delete("/items/{$item->id}")
            ->assertRedirect('/unread')
            ->assertSessionHas('undo', [$item->id]);

        $this->assertSoftDeleted($item);
        Storage::disk('local')->assertExists($item->storageDirectory().'/image.png');
        $this->get('/unread')->assertOk()->assertDontSee('Keep me')->assertSee('Undo');
        $this->get("/items/{$item->id}")->assertNotFound();
        $this->get('/trash')->assertOk()->assertSee('Keep me');

        $this->post('/trash/restore', ['ids' => [$item->id]])->assertRedirect();

        $item->refresh();
        $this->assertFalse($item->trashed());
        $this->assertSame(['keep'], $item->tags->pluck('name')->all());
        $this->assertSame(['Later'], $item->readingLists->pluck('name')->all());
    }

    /**
     * @since 0.22.0
     */
    public function test_a_bulk_delete_can_be_undone(): void
    {
        $ids = [$this->item()->id, $this->item()->id];

        $this->actingAs($this->user)->from('/unread')->post('/items/bulk', ['action' => 'delete', 'ids' => $ids])
            ->assertSessionHas('status', 'Moved to Trash: 2 items.')
            ->assertSessionHas('undo', $ids);
        $this->assertSame(0, Item::query()->count());

        $this->post('/trash/restore', ['ids' => $ids])->assertSessionHas('status', 'Restored 2 items.');
        $this->assertSame(2, Item::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_emptying_and_deleting_for_good_remove_the_files(): void
    {
        $one = $this->item();
        $two = $this->item();
        $kept = $this->item();
        $one->delete();
        $two->delete();

        $this->actingAs($this->user)->delete("/trash/{$kept->id}")->assertNotFound();
        $this->delete("/trash/{$one->id}")->assertRedirect();
        $this->assertModelMissing($one);
        Storage::disk('local')->assertMissing($one->storageDirectory().'/image.png');

        $this->delete('/trash')->assertRedirect();
        $this->assertModelMissing($two);
        Storage::disk('local')->assertMissing($two->storageDirectory().'/image.png');
        $this->assertNotSoftDeleted($kept);
        Storage::disk('local')->assertExists($kept->storageDirectory().'/image.png');
    }

    /**
     * @since 0.22.0
     */
    public function test_only_links_trashed_for_thirty_days_expire(): void
    {
        $old = $this->item();
        $recent = $this->item();
        $old->delete();

        $this->travel(2)->days();
        $recent->delete();
        $this->travel(28)->days();

        $this->assertSame(1, app(Trash::class)->purgeExpired());
        $this->assertModelMissing($old);
        $this->assertSoftDeleted($recent);
    }

    /**
     * @since 0.22.0
     */
    public function test_rolling_back_the_migration_removes_trashed_links_and_their_files(): void
    {
        $trashed = $this->item();
        $kept = $this->item();
        $trashed->delete();

        (require database_path('migrations/2026_12_22_000001_add_deleted_at_to_items_table.php'))->down();

        $this->assertFalse(Schema::hasColumn('items', 'deleted_at'));
        $this->assertSame([$kept->id], DB::table('items')->pluck('id')->all());
        Storage::disk('local')->assertMissing($trashed->storageDirectory().'/image.png');
        Storage::disk('local')->assertExists($kept->storageDirectory().'/image.png');
    }

    /**
     * @since 0.23.0
     */
    public function test_the_media_table_is_built_before_the_trash_exists(): void
    {
        $item = $this->item();
        (require database_path('migrations/2026_12_22_000001_add_deleted_at_to_items_table.php'))->down();
        Schema::drop('media_images');

        (require database_path('migrations/2026_12_13_000001_create_media_images_table.php'))->up();

        $this->assertSame([$item->id], DB::table('items')->pluck('id')->all());
        $this->assertTrue(Schema::hasTable('media_images'));
    }

    /**
     * Each permanent delete has its own limit.
     *
     * @since 0.22.0
     */
    public function test_permanent_deletes_are_rate_limited(): void
    {
        $this->actingAs($this->user);

        for ($i = 0; $i < 60; $i++) {
            $this->delete('/trash/999')->assertNotFound();
        }
        $this->delete('/trash/999')->assertTooManyRequests();

        for ($i = 0; $i < 5; $i++) {
            $this->delete('/trash')->assertRedirect();
        }
        $this->delete('/trash')->assertTooManyRequests();
    }

    /**
     * @since 0.22.0
     */
    public function test_saving_a_trashed_link_restores_it(): void
    {
        Queue::fake();
        $item = app(ItemSaver::class)->save('https://example.com/post', 'Post')->item;
        $item->delete();

        $result = app(ItemSaver::class)->save('https://example.com/post');

        $this->assertFalse($result->created);
        $this->assertSame($item->id, $result->item->id);
        $this->assertNotSoftDeleted($item);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_pocket_import_leaves_a_trashed_link_in_the_trash(): void
    {
        Queue::fake();
        $item = app(ItemSaver::class)->save('https://example.com/post')->item;
        $item->delete();
        $csv = tempnam(sys_get_temp_dir(), 'pocket');
        file_put_contents($csv, "title,url,time_added,tags,status\nPost,https://example.com/post,1700000000,again,unread\n");

        app(PocketImporter::class)->import($csv);

        $this->assertSoftDeleted($item);
        $this->assertSame(1, Item::withTrashed()->count());
        unlink($csv);
    }

    /**
     * @since 0.22.0
     */
    public function test_trashed_links_are_left_out_of_search_counts_exports_and_media(): void
    {
        $item = $this->item(['title' => 'Vanishing zebra']);
        DB::table('media_images')->insert(['item_id' => $item->id, 'filename' => str_repeat('a', 64).'.png', 'bytes' => 1, 'thumbnail_bytes' => 0, 'saved_at' => 0]);
        $item->delete();

        $this->actingAs($this->user);
        $this->get('/search?q=zebra')->assertOk()->assertDontSee('Vanishing zebra');
        $this->get('/media')->assertOk()->assertViewHas('totalImages', 0)->assertDontSee('Vanishing zebra');
        $this->assertSame(0, Tag::query()->withCount('items')->first()->items_count);
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get('/export/csv')->assertDontSee('Vanishing zebra');
    }

    /**
     * @since 0.22.0
     */
    public function test_merging_tags_keeps_the_tag_on_trashed_links(): void
    {
        $item = $this->item();
        $item->delete();
        $target = Tag::query()->findOrFail(Tag::idsForNames(['other'])[0]);
        $source = Tag::query()->where('name', 'keep')->firstOrFail();

        $this->actingAs($this->user)->patch("/tags/{$source->id}", ['name' => $target->name])->assertRedirect();

        $item->restore();
        $this->assertSame(['other'], $item->tags()->pluck('name')->all());
    }
}
