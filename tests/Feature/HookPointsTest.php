<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Hooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HookPointsTest extends TestCase
{
    use RefreshDatabase;

    private function hooks(): Hooks
    {
        return $this->app->make(Hooks::class);
    }

    /**
     * An add-on can add to any group.
     *
     * @since 0.23.0
     */
    public function test_the_navigation_filter_adds_items_to_a_group_and_to_the_top_level(): void
    {
        $this->hooks()->addFilter('docket.navigation', function (array $navigation): array {
            $entry = ['route' => 'tags.index', 'pattern' => ['billing.*'], 'icon' => 'tag', 'count' => 3];
            $navigation['main']['items']['billing'] = $entry + ['label' => 'Billing zzz'];
            $navigation['manage']['items']['plan'] = $entry + ['label' => 'Plan zzz'];

            return $navigation;
        });

        $response = $this->actingAs(User::factory()->create())->get('/')->assertOk();

        $this->assertSame(2, substr_count($response->getContent(), 'Billing zzz'));
        $this->assertSame(2, substr_count($response->getContent(), 'Plan zzz'));
    }
}
