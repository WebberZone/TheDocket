<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The reader's Listen control. Speaking is tested in tests/js/listen.test.js.
 *
 * @since 0.22.0
 */
class ListenTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    public function test_an_article_offers_listen(): void
    {
        $item = Item::factory()->create(['content_html' => '<p>Hello.</p>']);

        $this->actingAs(User::factory()->create())->get(route('items.show', $item))
            ->assertOk()
            ->assertSee('x-data="listen"', false)
            ->assertSee('data-listen-text', false);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_link_without_an_article_does_not(): void
    {
        $item = Item::factory()->create(['content_html' => null]);

        $this->actingAs(User::factory()->create())->get(route('items.show', $item))
            ->assertOk()
            ->assertDontSee('x-data="listen"', false);
    }
}
