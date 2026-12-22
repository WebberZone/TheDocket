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
     * Groups open and saved views are capped.
     *
     * @since 0.23.0
     */
    public function test_the_group_of_the_current_page_is_open_and_shows_five_saved_views(): void
    {
        foreach (range(1, 7) as $number) {
            SavedView::query()->create(['name' => "View {$number}", 'filters' => []]);
        }
        Item::factory()->create(['remind_on' => today()]);
        $this->actingAs(User::factory()->create());

        $html = (string) $this->get('/tags')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-nav-group="library"\s+open/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-nav-group="manage"\s+open/', $html);
        $this->assertStringContainsString('View 5', $html);
        $this->assertStringNotContainsString('View 6', $html);

        $this->assertDoesNotMatchRegularExpression('/data-nav-group="library"\s+open/', (string) $this->get('/')->getContent());
    }
}
