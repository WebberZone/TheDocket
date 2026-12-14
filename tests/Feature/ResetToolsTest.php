<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ReadingList;
use App\Models\SavedView;
use App\Models\Tag;
use App\Models\User;
use App\Services\Installer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResetToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_tools_page_explains_both_reset_modes_and_requires_typed_phrases(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/tools')
            ->assertOk()
            ->assertSee('Danger zone: reset Docket')
            ->assertSee('RESET CONTENT')
            ->assertSee('RESET INSTALLATION')
            ->assertSee('Current password');
    }

    public function test_content_reset_removes_the_library_and_images_but_keeps_account_and_settings(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['password' => Hash::make('owner-password')]);
        $item = $this->createLibraryItem();
        SavedView::query()->create(['name' => 'Quick reads', 'filters' => ['state' => 'inbox'], 'sort' => 'newest']);
        Storage::disk('local')->put("items/{$item->id}/image.png", 'image-bytes');
        DB::table('settings')->insert([
            'key' => 'fetch.timeout',
            'value' => json_encode(25),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config(['queue.default' => 'database']);
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => time(),
            'created_at' => time(),
        ]);

        $this->actingAs($user)->post('/tools/reset/content', [
            'password' => 'owner-password',
            'confirmation' => 'RESET CONTENT',
        ])->assertRedirect('/tools')
            ->assertSessionHas('status');

        $this->assertSame(1, User::query()->count());
        $this->assertSame(0, Item::query()->count());
        $this->assertSame(0, Tag::query()->count());
        $this->assertSame(0, ReadingList::query()->count());
        $this->assertSame(0, SavedView::query()->count());
        $this->assertSame(0, DB::table('items_fts')->count());
        $this->assertSame(1, DB::table('settings')->count());
        $this->assertSame(0, DB::table('jobs')->count());
        Storage::disk('local')->assertMissing("items/{$item->id}/image.png");
        $this->assertSame(1, Item::factory()->create()->id);
    }

    public function test_content_reset_rejects_wrong_password_or_confirmation_without_deleting_data(): void
    {
        $user = User::factory()->create(['password' => Hash::make('owner-password')]);
        $item = $this->createLibraryItem();
        SavedView::query()->create(['name' => 'Quick reads', 'filters' => ['state' => 'inbox'], 'sort' => 'newest']);

        $this->actingAs($user)->from('/tools')->post('/tools/reset/content', [
            'password' => 'wrong-password',
            'confirmation' => 'RESET CONTENT',
        ])->assertRedirect('/tools')->assertSessionHasErrors('password');

        $this->actingAs($user)->from('/tools')->post('/tools/reset/content', [
            'password' => 'owner-password',
            'confirmation' => 'delete',
        ])->assertRedirect('/tools')->assertSessionHasErrors('confirmation');

        $this->assertDatabaseHas('items', ['id' => $item->id]);
        $this->assertDatabaseCount('saved_views', 1);
    }

    public function test_installation_reset_clears_app_data_and_only_opens_installer_to_this_browser(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['password' => Hash::make('owner-password')]);
        $item = $this->createLibraryItem();
        SavedView::query()->create(['name' => 'Quick reads', 'filters' => ['state' => 'inbox'], 'sort' => 'newest']);
        DB::table('settings')->insert([
            'key' => 'fetch.timeout',
            'value' => json_encode(25),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => 'Test token',
            'token' => str_repeat('a', 64),
            'abilities' => '["*"]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config(['docket.scheduler.heartbeat_path' => $this->installState.'/heartbeat']);
        File::ensureDirectoryExists($this->installState);
        file_put_contents($this->installState.'/heartbeat', 'beat');
        app(Installer::class)->markInstalled();
        app(Installer::class)->cronToken();

        $response = $this->actingAs($user)->post('/tools/reset/installation', [
            'password' => 'owner-password',
            'confirmation' => 'RESET INSTALLATION',
        ]);

        $response->assertRedirect('/install')
            ->assertCookie('docket_install_reset');
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Item::query()->count());
        $this->assertSame(0, SavedView::query()->count());
        $this->assertSame(0, DB::table('settings')->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertFileDoesNotExist($this->installState.'/installed');
        $this->assertFileDoesNotExist($this->installState.'/cron-token');
        $this->assertFileDoesNotExist($this->installState.'/heartbeat');

        $cookie = $response->getCookie('docket_install_reset');
        $this->get('/install')->assertNotFound();
        $this->withUnencryptedCookie('docket_install_reset', $cookie->getValue())
            ->get('/install')
            ->assertOk()
            ->assertSee('Welcome to the Docket installer');

        app(Installer::class)->markInstalled();
        $this->assertFileDoesNotExist($this->installState.'/reset-access');
        $this->get('/install')->assertRedirect('/login');
    }

    protected function createLibraryItem(): Item
    {
        $item = Item::factory()->create();
        $tag = Tag::query()->create(['name' => 'WordPress', 'slug' => 'wordpress']);
        $list = ReadingList::query()->create(['name' => 'Reading list']);
        $item->tags()->attach($tag);
        $item->readingLists()->attach($list);

        return $item;
    }
}
