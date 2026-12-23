<?php

namespace Tests\Feature;

use App\Enums\Area;
use App\Enums\SettingsSection;
use App\Models\User;
use App\Services\Ai\Providers;
use App\Services\Mail\MailProviders;
use App\Services\Sync\Destinations;
use App\Services\Sync\ReadwiseSync;
use App\Support\Guide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Each screen links to its page in the documentation.
 *
 * @since 0.23.0
 */
class GuideLinkTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.23.0
     */
    public function test_screens_and_settings_tabs_link_to_pages_that_exist(): void
    {
        foreach (Guide::PAGES as $screen => $slug) {
            $this->assertFileExists(base_path("docs/{$slug}.md"));
            $this->assertTrue(str_starts_with($screen, 'settings.') || Area::tryFrom($screen) !== null, $screen);
        }

        foreach ([Providers::class, Destinations::class, MailProviders::class] as $registry) {
            foreach (app($registry)->all() as $connection) {
                if ($connection->guide() !== null) {
                    $this->assertFileExists(base_path("docs/{$connection->guide()}.md"));
                }
            }
        }

        foreach (SettingsSection::cases() as $section) {
            $this->assertArrayHasKey('settings.'.$section->value, Guide::PAGES);
        }

        $this->actingAs(User::factory()->create());
        $this->get('/settings/email')->assertSee(Guide::url('email'), false);
        $this->get(route('dashboard'))->assertSee(Guide::url('dashboard-and-status'), false);
    }

    /**
     * @since 0.23.0
     */
    public function test_a_locked_card_still_links_to_its_guide(): void
    {
        session()->forget('auth.password_confirmed_at');

        $this->withViewErrors([])
            ->blade('<x-connection-card :connection="$connection" action="/x" kind="sync" />', ['connection' => app(ReadwiseSync::class)])
            ->assertSee('/docs/readwise/');
    }
}
