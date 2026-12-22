<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The grouped menu.
 *
 * @since 0.23.0
 */
class NavigationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Saved views stay out of the menu.
     *
     * @since 0.23.0
     */
    public function test_the_group_of_the_current_page_is_open_and_leaves_saved_views_out(): void
    {
        SavedView::query()->create(['name' => 'Morning reads', 'filters' => []]);
        Item::factory()->create(['remind_on' => today()]);
        $this->actingAs(User::factory()->create());

        $html = (string) $this->get('/tags')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-nav-group="library"\s+open/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-nav-group="manage"\s+open/', $html);
        $this->assertStringNotContainsString('Morning reads', $html);

        $this->assertDoesNotMatchRegularExpression('/data-nav-group="library"\s+open/', (string) $this->get('/')->getContent());
    }
}
