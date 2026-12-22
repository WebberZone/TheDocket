<?php

namespace Tests\Feature\Accessibility;

use App\Models\Item;
use App\Models\User;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_pages_have_a_primary_heading_and_navigation(): void
    {
        app(Settings::class)->set('link_check.enabled', true);
        app(Settings::class)->set('screenshots.enabled', true);
        $item = Item::factory()->fetched()->create();
        $user = User::factory()->create();
        $paths = [
            '/',
            '/archive',
            '/favourites',
            '/tags',
            '/lists',
            '/import',
            '/settings/reading',
            '/settings/features',
            '/reminders',
            '/settings/rules',
            '/settings/email-capture',
            '/broken-links',
            '/settings/fetching',
            '/settings/screenshots',
            '/settings/email',
            '/settings/backups',
            '/settings/security',
            '/settings/server',
            '/tools',
            '/profile',
            "/items/{$item->id}",
        ];

        foreach ($paths as $path) {
            $response = $this->actingAs($user)->get($path)->assertOk();
            $html = $response->getContent();

            $this->assertSame(1, preg_match_all('/<h1\b/i', $html), "Expected exactly one page heading at {$path}.");
            $response->assertSee('<nav aria-label="Primary"', false)
                ->assertSee('<nav aria-label="Mobile primary"', false)
                ->assertSee('aria-label="Toggle navigation menu"', false);
        }
    }
}
