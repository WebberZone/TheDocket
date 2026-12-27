<?php

namespace Tests\Feature;

use App\Models\ReadingList;
use App\Models\User;
use App\Services\Hooks;
use App\Support\Branding;
use Illuminate\Auth\Notifications\ResetPassword;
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

    public function test_an_add_on_can_grant_remove_and_add_permissions(): void
    {
        $user = User::factory()->create();
        app(Hooks::class)->addFilter('docket.permissions', fn (array $names): array => [...array_diff($names, ['run-tools']), 'my-add-on']);
        $this->actingAs($user);

        $this->assertTrue($user->can('my-add-on'));
        $this->assertTrue($user->can('view-status'));
        $this->assertFalse($user->can('run-tools'));
        $this->get('/tools')->assertNotFound();

        // Settings holds one's own tabs; the admin ones are apart.
        $this->get('/settings/reading')->assertSee(route('settings.show', 'security'))->assertDontSee(route('settings.show', 'server'));
        $this->get('/settings/admin')->assertRedirect('/settings/fetching');

        // Only the side being shown is current in the menu.
        foreach (['reading' => 'settings.edit', 'server' => 'settings.admin'] as $section => $current) {
            preg_match_all('/<a href="([^"]+)"[^>]*aria-current="page"/', (string) $this->get('/settings/'.$section)->getContent(), $links);
            $this->assertContains(route($current), $links[1]);
            $this->assertNotContains(route($current === 'settings.edit' ? 'settings.admin' : 'settings.edit'), $links[1]);
        }

        // With nothing permitted there is no Admin group and no landing.
        app(Hooks::class)->addFilter('docket.permissions', fn (): array => []);
        app()->forgetScopedInstances();
        $this->get('/settings/admin')->assertNotFound();
        $this->get('/')->assertDontSee('data-nav-group="admin"', false);
    }

    public function test_the_public_footer_action_receives_the_list_at_the_end_of_main(): void
    {
        $list = ReadingList::query()->create(['name' => 'Shared']);
        $list->forceFill(['share_token' => str_repeat('a', 40)])->save();
        $this->hooks()->addAction('docket.public.footer', function (ReadingList $which): void {
            echo '<p id="cloud-footer">'.e($which->name).'</p>';
        });

        $html = $this->get('/l/'.$list->share_token)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<p id="cloud-footer">Shared</p>\s*</main>#', $html);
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
        $pages[] = $this->get(route('capture.index'))->assertOk()->assertSee('Connect to Reading <Room>');
        $this->get(route('capture.shortcut.download'))->assertOk()->assertDownload('Share to Reading Room.shortcut');

        foreach ($pages as $page) {
            $page->assertSee('Reading <Room>')->assertSee('/brand/logo.svg')->assertSee('/brand/brand.css')
                ->assertDontSee('/icons/')->assertDontSee('thedocket.uk');
            $this->assertDoesNotMatchRegularExpression('/\bDocket\b/', strip_tags($page->getContent()));
        }

        // The framework's own emails, and names that XML and formats would trip over.
        $this->hooks()->addFilter('docket.brand.name', fn (): string => 'Read & 100% Co');
        Branding::apply();
        $mail = (string) (new ResetPassword('token'))->toMail(User::first())->render();
        $this->assertStringContainsString('Read &amp; 100% Co', $mail);
        $this->assertStringNotContainsString('Docket', $mail);
        $this->assertSame('Read & 100% Co', config('mail.from.name'));
        $this->assertStringContainsString('<title>Read &amp; 100% Co feeds</title>', $this->withSession(['auth.password_confirmed_at' => time()])->get(route('feeds.export'))->assertOk()->getContent());
        $this->hooks()->addFilter('docket.brand.name', fn (): string => 'Reading <Room>');

        auth()->logout();
        $this->get('/app.webmanifest')->assertOk()->assertCookieMissing(config('session.cookie'))
            ->assertJsonPath('name', 'Reading <Room>')->assertJsonPath('icons.2.src', '/brand/icon.png');
    }
}
