<?php

namespace Tests\Feature;

use App\Http\Controllers\LayoutController;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Item lists as a list or a grid.
 *
 * @since 0.23.0
 */
class ListLayoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The choice is kept in the browser, both layouts carry the same controls
     * and a longer page costs no more queries.
     *
     * @since 0.23.0
     */
    public function test_the_chosen_layout_is_remembered_and_costs_no_query_per_item(): void
    {
        // The database cache, so that reading a setting once per card would show.
        config(['cache.default' => 'database']);
        $this->actingAs(User::factory()->create());

        $this->post(route('layout.update'), ['layout' => 'grid'])->assertCookie(LayoutController::COOKIE, 'grid');
        $this->post(route('layout.update'), ['layout' => 'wall'])->assertSessionHasErrors('layout');

        foreach (['list', 'grid'] as $layout) {
            $this->withCookie(LayoutController::COOKIE, $layout);
            Item::query()->forceDelete();
            $counts = [];

            foreach ([2, 20] as $total) {
                Item::factory()->count($total - Item::query()->count())->create(['remind_on' => today()]);
                $this->get('/unread')->assertOk();
                DB::enableQueryLog();
                DB::flushQueryLog();
                $html = (string) $this->get('/unread')->getContent();
                $counts[] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }

            $this->assertSame($counts[0], $counts[1], $layout);
            $this->assertSame($layout === 'grid', str_contains($html, 'aspect-[7/5]'));

            foreach (['data-shortcut-row', 'data-shortcut-open', 'data-shortcut="archive"', 'data-shortcut="favourite"', 'data-shortcut="delete"', 'name="ids[]"'] as $hook) {
                $this->assertSame(20, substr_count($html, $hook), "{$layout}: {$hook}");
            }
        }
    }
}
