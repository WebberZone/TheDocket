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

    /**
     * No page a visitor or the owner sees mixes the two brands.
     *
     * @since 0.23.0
     */
    public function test_the_brand_filters_replace_the_name_logo_icons_and_colors(): void
    {
        $this->get('/login')->assertSee('Docket')->assertSee('/icons/icon.svg');

        $brand = [
            'name' => 'Reading <Room>',
            'tagline' => null,
            'logo' => '/brand/logo.svg',
            'icons' => ['icon' => '/brand/icon.png'],
            'stylesheets' => ['/brand/brand.css'],
            'guide_url' => null,
        ];

        foreach ($brand as $part => $value) {
            $this->hooks()->addFilter('docket.brand.'.$part, fn (): mixed => $value);
        }

        $pages = [$this->get('/login')->assertOk()];
        $this->actingAs(User::factory()->create());
        $pages[] = $this->get('/')->assertOk();
        $pages[] = $this->get('/unread')->assertOk();
        $pages[] = $this->get('/save?url=https://example.com/a')->assertOk()->assertSee('Save this link to Reading <Room>?');

        foreach ($pages as $page) {
            $page->assertSee('Reading <Room>')->assertSee('/brand/logo.svg')->assertSee('/brand/brand.css')
                ->assertDontSee('/icons/')->assertDontSee('thedocket.uk');
            $this->assertDoesNotMatchRegularExpression('/\bDocket\b/', strip_tags($page->getContent()));
        }

        auth()->logout();
        $this->get('/app.webmanifest')->assertOk()->assertCookieMissing(config('session.cookie'))
            ->assertJsonPath('name', 'Reading <Room>')->assertJsonPath('icons.2.src', '/brand/icon.png');
    }
}
