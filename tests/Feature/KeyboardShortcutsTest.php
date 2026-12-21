<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The markup the keyboard shortcuts hang off. The key handling itself is
 * tested in tests/js/shortcuts.test.js.
 *
 * @since 0.22.0
 */
class KeyboardShortcutsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * List rows offer every action a key can take.
     *
     * @since 0.22.0
     */
    public function test_list_rows_are_marked_up_for_shortcuts(): void
    {
        Item::factory()->create();

        $this->actingAs(User::factory()->create())->get('/unread')
            ->assertOk()
            ->assertSee('data-shortcut-row', false)
            ->assertSee('data-shortcut-open', false)
            ->assertSee('data-shortcut="archive"', false)
            ->assertSee('data-shortcut="favourite"', false)
            ->assertSee('data-shortcut="delete"', false)
            ->assertSee('id="shortcuts-dialog"', false)
            ->assertSee('data-shortcuts-toggle', false);
    }

    /**
     * The reader offers the same actions, and its tag field.
     *
     * @since 0.22.0
     */
    public function test_the_reader_is_marked_up_for_shortcuts(): void
    {
        $item = Item::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('items.show', $item))
            ->assertOk()
            ->assertSee('data-shortcut="archive"', false)
            ->assertSee('data-shortcut="favourite"', false)
            ->assertSee('data-shortcut="delete"', false)
            ->assertSee('data-shortcut-tags', false)
            ->assertSee('id="shortcuts-dialog"', false);
    }
}
