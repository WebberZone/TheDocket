<?php

namespace Tests\Feature;

use App\Enums\FetchStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\GitHubReleaseUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_tools_page_requires_authentication(): void
    {
        $this->get('/tools')->assertRedirect('/login');
        $this->post('/tools/clear-cache')->assertRedirect('/login');
    }

    public function test_release_notes_render_as_safe_markdown(): void
    {
        $notes = "### Added\n\n- Add **Share to Docket** and [read the guide](https://example.test/docs).\n\n<script>alert(1)</script>\n\n[unsafe](javascript:alert(1))";

        $this->actingAs(User::factory()->create())
            ->withSession(['release_update' => [
                'available' => true,
                'latest' => '0.18.0',
                'current' => '0.17.0',
                'download_size' => 1_000_000,
                'notes' => $notes,
                'current_is_newer' => false,
            ]])
            ->get('/tools')
            ->assertOk()
            ->assertSee('<h3>Added</h3>', false)
            ->assertSee('<strong>Share to Docket</strong>', false)
            ->assertSee('<a href="https://example.test/docs">read the guide</a>', false)
            ->assertDontSee('<script>', false)
            ->assertDontSee('href="javascript:', false)
            ->assertSee('View update details')
            ->assertSee('id="release-details-dialog"', false)
            ->assertSee('Docket update details')
            ->assertSee('What\'s new since 0.17.0')
            ->assertSee('Loading release notes…')
            ->assertDontSee('<summary class="cursor-pointer text-sm font-medium text-slate-700">Release notes</summary>', false);

        $html = (string) $this->actingAs(User::factory()->create())
            ->withSession(['release_update' => [
                'available' => true,
                'latest' => '0.18.0',
                'current' => '0.17.0',
                'download_size' => 1_000_000,
                'notes' => $notes,
                'current_is_newer' => false,
            ]])
            ->get('/tools')
            ->assertOk()
            ->getContent();

        $installAction = route('tools.updates.install', [], false);
        $this->assertSame(2, substr_count($html, 'data-release-install'));
        $this->assertSame(2, substr_count($html, 'action="'.$installAction.'"'));
        $this->assertSame(2, substr_count($html, 'name="version" value="0.18.0"'));
    }

    public function test_release_history_renders_safe_markdown_for_each_newer_stable_release(): void
    {
        Cache::flush();
        Cache::put(GitHubReleaseUpdater::NOTICE_KEY, '99.0.1');
        config(['app.timezone' => 'UTC']);
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases*' => Http::response([
                [
                    'tag_name' => 'v99.0.1',
                    'draft' => false,
                    'prerelease' => false,
                    'published_at' => '2026-12-15T00:00:00Z',
                    'body' => null,
                ],
                [
                    'tag_name' => 'v99.0.0',
                    'draft' => false,
                    'prerelease' => false,
                    'published_at' => '2026-12-01T00:00:00Z',
                    'body' => "### Added\n\n- **Current** and [the guide](https://example.test/docs).\n\n<script>alert(1)</script>\n\n[unsafe](javascript:alert(1))",
                ],
            ], 200),
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->getJson('/tools/updates/history');

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('incomplete', false)
            ->assertJsonPath('releases.0.version', '99.0.1')
            ->assertJsonPath('releases.0.latest', true)
            ->assertJsonPath('releases.0.published_label', 'December 15, 2026')
            ->assertJsonPath('releases.0.html', '<p>This release has no notes.</p>')
            ->assertJsonPath('releases.1.version', '99.0.0')
            ->assertJsonPath('releases.1.latest', false);

        $html = (string) $response->json('releases.1.html');
        $this->assertStringContainsString('<h3>Added</h3>', $html);
        $this->assertStringContainsString('<strong>Current</strong>', $html);
        $this->assertStringContainsString('<a href="https://example.test/docs">the guide</a>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_release_history_still_loads_after_the_tools_page_has_shown_the_update(): void
    {
        Cache::flush();
        $archive = 'docket-99.0.1.zip';
        $release = fn (string $version): array => [
            'tag_name' => 'v'.$version,
            'draft' => false,
            'prerelease' => false,
            'published_at' => '2026-12-15T00:00:00Z',
            'body' => 'Notes for '.$version,
        ];
        $asset = fn (string $name): array => [
            'name' => $name,
            'size' => 1000,
            'browser_download_url' => 'https://github.com/WebberZone/TheDocket/releases/download/v99.0.1/'.$name,
        ];
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases/latest' => Http::response(
                [...$release('99.0.1'), 'assets' => [$asset($archive), $asset($archive.'.sha256')]],
            ),
            'https://api.github.com/repos/WebberZone/TheDocket/releases*' => Http::response([$release('99.0.1'), $release('99.0.0')]),
        ]);

        $root = storage_path('framework/testing/release-root');
        File::ensureDirectoryExists($root.'/public');
        File::put($root.'/public/index.php', '');
        $this->app->instance(GitHubReleaseUpdater::class, new GitHubReleaseUpdater($root));

        try {
            $this->actingAs(User::factory()->create())->post('/tools/updates/check')->assertRedirect('/tools');
            $this->get('/tools')->assertOk()->assertSee('Docket 99.0.1 is available');

            for ($opening = 1; $opening <= 2; $opening++) {
                $this->getJson('/tools/updates/history')
                    ->assertOk()
                    ->assertJsonPath('ok', true)
                    ->assertJsonPath('releases.0.version', '99.0.1')
                    ->assertJsonPath('releases.1.version', '99.0.0');
            }
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_release_history_failure_falls_back_without_blocking_installation(): void
    {
        Cache::flush();
        Cache::put(GitHubReleaseUpdater::NOTICE_KEY, '99.0.0');
        Http::fake([
            'https://api.github.com/repos/WebberZone/TheDocket/releases*' => Http::response('rate limited', 429),
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson('/tools/updates/history')
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', 'GitHub is limiting release history requests. Showing the latest release notes instead.');

        $this->from('/tools')
            ->post('/tools/updates/install', ['version' => '99.0.0'])
            ->assertOk()
            ->assertSee('Installing Docket 99.0.0');
    }

    public function test_release_history_requires_a_checked_update_and_authentication(): void
    {
        $this->getJson('/tools/updates/history')->assertUnauthorized();

        $this->actingAs(User::factory()->create())
            ->getJson('/tools/updates/history')
            ->assertStatus(409)
            ->assertJsonPath('ok', false);

        $this->from('/tools')
            ->post('/tools/updates/install', ['version' => '0.20.1-beta'])
            ->assertSessionHasErrors('version');
    }

    public function test_quick_add_is_a_native_modal_dialog(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/tools')
            ->assertOk()
            ->assertSee('<dialog id="quick-add-dialog" class="docket-dialog" aria-labelledby="quick-add-title"', false)
            ->assertSee('data-dialog-open="quick-add-dialog" aria-label="Add a link" aria-haspopup="dialog" aria-controls="quick-add-dialog"', false)
            ->assertSee('id="quick-add-url"', false)
            ->assertSee('autofocus', false);
    }

    public function test_quick_add_reopens_after_url_validation_fails(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/tools')
            ->followingRedirects()
            ->post('/items', ['url' => ''])
            ->assertOk()
            ->assertSee('data-open-on-load', false)
            ->assertSee('The url field is required.');
    }

    public function test_running_a_tool_flashes_its_console_output(): void
    {
        $response = $this->actingAs(User::factory()->create())->post('/tools/clear-cache');

        $response->assertRedirect(route('tools.index'));
        $response->assertSessionHas('tool_ran', 'Clear cache');
        $response->assertSessionHas('tool_exit_code', 0);
        $response->assertSessionHas('tool_output');
    }

    public function test_unknown_tool_returns_404_rather_than_running_anything(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/tools/rm-rf-everything')
            ->assertNotFound();
    }

    public function test_refetch_tool_queues_failed_and_pending_items_only(): void
    {
        Queue::fake();

        $failed = Item::factory()->failed()->create();
        $pending = Item::factory()->create();
        Item::factory()->fetched()->create();

        $this->actingAs(User::factory()->create())
            ->post('/tools/refetch')
            ->assertRedirect(route('tools.index'));

        Queue::assertPushed(FetchItemContent::class, 2);
        Queue::assertPushed(FetchItemContent::class, fn (FetchItemContent $job) => $job->item->is($failed));
        Queue::assertPushed(FetchItemContent::class, fn (FetchItemContent $job) => $job->item->is($pending));

        $this->assertSame(FetchStatus::Pending, $failed->refresh()->fetch_status);
        $this->assertNull($failed->fetch_error);
    }

    public function test_refetch_command_targets_one_item_or_everything(): void
    {
        Queue::fake();

        $item = Item::factory()->fetched()->create();
        Item::factory()->fetched()->create();

        $this->artisan('docket:refetch', ['item' => $item->id])
            ->expectsOutputToContain("Queued item {$item->id}")
            ->assertSuccessful();

        Queue::assertPushed(FetchItemContent::class, 1);

        $this->artisan('docket:refetch', ['--all' => true])
            ->expectsOutputToContain('Queued 2 item(s)')
            ->assertSuccessful();

        $this->artisan('docket:refetch', ['item' => 999999])
            ->expectsOutputToContain('Item 999999 not found.')
            ->assertFailed();
    }
}
