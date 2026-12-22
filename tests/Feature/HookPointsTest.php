<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Hooks;
use Illuminate\Container\Container;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ServiceProvider;
use Tests\TestCase;

class HookPointsTest extends TestCase
{
    use RefreshDatabase;

    private function hooks(): Hooks
    {
        return $this->app->make(Hooks::class);
    }

    public function test_the_registry_is_one_instance_for_the_whole_app(): void
    {
        $this->assertSame($this->hooks(), $this->app->make(Hooks::class));
    }

    public function test_a_callback_added_before_any_binding_exists_survives(): void
    {
        $container = new Container();
        $container->make(Hooks::class)->addFilter('early', fn (string $v): string => $v.'!');

        $this->assertSame('hi!', $container->make(Hooks::class)->filter('early', 'hi'));
    }

    public function test_a_provider_can_register_hooks_when_it_boots(): void
    {
        $this->app->register(new class($this->app) extends ServiceProvider
        {
            public function boot(): void
            {
                $this->app->make(Hooks::class)->addAction('docket.layout.notices', function (): void {
                    echo '<p>From a provider</p>';
                });
            }
        });

        $this->actingAs(User::factory()->create())->get('/')->assertSee('<p>From a provider</p>', false);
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

    public function test_the_navigation_filter_runs_after_the_hosted_filtering(): void
    {
        config(['docket.hosted' => true]);
        $groups = [];
        $this->hooks()->addFilter('docket.navigation', function (array $navigation) use (&$groups): array {
            $groups = array_map(fn (array $group): array => array_keys($group['items']), $navigation);

            return $navigation;
        });

        $this->actingAs(User::factory()->create())->get('/')->assertOk();

        $this->assertSame(['main', 'library', 'add', 'manage'], array_keys($groups));
        $this->assertContains('dashboard', $groups['main']);
        $this->assertNotContains('status', $groups['manage']);
    }

    /**
     * Removed items and empty groups are not drawn.
     *
     * @since 0.23.0
     */
    public function test_the_navigation_filter_can_remove_items_and_empty_groups_disappear(): void
    {
        $this->hooks()->addFilter('docket.navigation', function (array $navigation): array {
            unset($navigation['library']['items']['trash']);
            $navigation['add']['items'] = [];

            return $navigation;
        });

        $this->actingAs(User::factory()->create())->get('/')
            ->assertDontSee(route('trash.index'), false)
            ->assertDontSee('data-nav-group="add"', false);
    }

    public function test_the_navigation_is_unchanged_without_callbacks(): void
    {
        $user = User::factory()->create();
        $bare = $this->actingAs($user)->get('/')->getContent();

        $this->hooks()->addFilter('docket.navigation', fn (array $navigation): array => $navigation);
        $passedThrough = $this->actingAs($user)->get('/')->getContent();

        $this->assertSame($this->squash($bare), $this->squash($passedThrough));
        $this->assertStringContainsString(route('trash.index'), $bare);
    }

    public function test_the_notices_action_echoes_inside_main_above_the_status_block(): void
    {
        $this->hooks()->addAction('docket.layout.notices', function (): void {
            echo '<aside id="cloud-notice">'.e('Trial ends <soon>').'</aside>';
        });

        $html = $this->actingAs(User::factory()->create())
            ->withSession(['status' => 'Saved the thing'])
            ->get('/')
            ->assertOk()
            ->getContent();

        $main = strpos($html, '<main id="main-content"');
        $notice = strpos($html, '<aside id="cloud-notice">Trial ends &lt;soon&gt;</aside>');
        $status = strpos($html, 'Saved the thing');

        $this->assertNotFalse($main);
        $this->assertNotFalse($notice);
        $this->assertGreaterThan($main, $notice);
        $this->assertGreaterThan($notice, $status);
    }

    public function test_the_notices_action_adds_no_wrapper_without_callbacks(): void
    {
        $html = $this->actingAs(User::factory()->create())->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('cloud-notice', $html);
        $this->assertDoesNotMatchRegularExpression('#<main[^>]*>\s*<div[^>]*>\s*</div>#', $html);
        $this->assertSame(1, preg_match('#<main id="main-content" tabindex="-1">\s*<#', $html));
    }

    public function test_the_profile_action_receives_the_user_after_the_password_card(): void
    {
        $user = User::factory()->create(['name' => 'Alice Example']);
        $received = null;
        $this->hooks()->addAction('docket.profile.sections', function (User $who) use (&$received): void {
            $received = $who;
            echo '<section id="cloud-section">'.e($who->name).'</section>';
        });

        $html = $this->actingAs($user)->get('/profile')->assertOk()->getContent();

        $this->assertTrue($user->is($received));
        $this->assertGreaterThan(strpos($html, 'Update Password'), strpos($html, '<section id="cloud-section">Alice Example</section>'));
    }

    public function test_the_profile_page_is_unchanged_without_callbacks(): void
    {
        $user = User::factory()->create();
        $bare = $this->actingAs($user)->get('/profile')->assertOk()->getContent();

        $this->hooks()->addAction('docket.profile.sections', function (): void {});
        $passedThrough = $this->actingAs($user)->get('/profile')->getContent();

        $this->assertStringNotContainsString('cloud-section', $bare);
        $this->assertSame($this->squash($bare), $this->squash($passedThrough));
    }

    /**
     * The page with whitespace and the per-request tokens collapsed.
     */
    private function squash(string $html): string
    {
        $html = preg_replace('#(name="csrf-token" content=")[^"]*#', '$1', $html);
        $html = preg_replace('#(name="_token" value=")[^"]*#', '$1', $html);
        $html = preg_replace('#nonce="[^"]*"#', 'nonce=""', $html);

        return preg_replace('/\s+/', ' ', $html);
    }
}
