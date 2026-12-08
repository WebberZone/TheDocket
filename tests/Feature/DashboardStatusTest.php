<?php

namespace Tests\Feature;

use App\Enums\FetchStatus;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Models\User;
use App\Services\SchedulerHeartbeat;
use App\Support\Docket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Tests\TestCase;

class DashboardStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_queue_summaries_and_named_collections_without_bodies(): void
    {
        $user = User::factory()->create();
        Item::factory()->fetched()->create(['title' => 'Unread story', 'content_html' => '<p>body secret</p>']);
        Item::factory()->failed()->create();
        Tag::factory()->create(['name' => 'Research', 'slug' => 'research']);
        ReadingList::query()->create(['name' => 'WordPress']);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('Unread story')
            ->assertSee('Research')
            ->assertSee('WordPress')
            ->assertDontSee('body secret');
    }

    public function test_dashboard_shows_real_fetch_errors_quietly_and_excludes_link_only_pages(): void
    {
        Item::factory()->failed('Connection timed out')->create(['title' => 'Genuine fetch error']);
        Item::factory()->noArticle()->archived()->create(['title' => 'Link-only homepage']);

        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('Fetch errors')
            ->assertSee('Genuine fetch error')
            ->assertSee('View all (1)')
            ->assertDontSee('Link-only homepage')
            ->assertDontSee('Fetch failures');
    }

    public function test_dashboard_hides_fetch_error_section_when_no_items_failed(): void
    {
        Item::factory()->noArticle()->create(['title' => 'A site homepage']);

        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('A site homepage')
            ->assertDontSee('Fetch errors')
            ->assertDontSee('Fetch failures');
    }

    public function test_migration_reclassifies_previously_recorded_link_heavy_pages(): void
    {
        $legacy = Item::factory()->failed('This page looks like a link-heavy landing page. Docket could not find an article to save; open the original link instead.')
            ->create();
        $realFailure = Item::factory()->failed('The site responded with HTTP 503.')->create();
        $migration = require database_path('migrations/2026_12_08_000001_classify_link_heavy_landing_pages.php');

        $migration->up();

        $this->assertSame(FetchStatus::NoArticle, $legacy->refresh()->fetch_status);
        $this->assertNull($legacy->fetch_error);
        $this->assertSame(FetchStatus::Failed, $realFailure->refresh()->fetch_status);
        $this->assertSame('The site responded with HTTP 503.', $realFailure->fetch_error);
    }

    public function test_dashboard_failure_filter_includes_failed_items_with_a_retry_action(): void
    {
        $failed = Item::factory()->failed()->archived()->create(['title' => 'Retry this story']);

        $this->actingAs(User::factory()->create())
            ->get('/unread?fetch=failed')
            ->assertOk()
            ->assertSee('Retry this story')
            ->assertSee(route('items.retry', $failed, false));
    }

    public function test_status_page_is_private_and_redacts_diagnostic_details(): void
    {
        $this->get('/status')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())
            ->get('/status')
            ->assertOk()
            ->assertSee('System status')
            ->assertSee('Database')
            ->assertSee('Article storage')
            ->assertDontSee(base_path());
    }

    public function test_status_page_shows_application_version_runtime_details_and_requirements(): void
    {
        config(['docket.scheduler.heartbeat_path' => $this->installState.'/heartbeat']);
        File::ensureDirectoryExists($this->installState);
        app(SchedulerHeartbeat::class)->beat();

        $this->actingAs(User::factory()->create())
            ->get('/status')
            ->assertOk()
            ->assertSee('Operational')
            ->assertSee('Installation details')
            ->assertSee('Docket version')
            ->assertSee(Docket::VERSION)
            ->assertSee('Laravel version')
            ->assertSee('Timezone')
            ->assertSee('Runtime requirements')
            ->assertSee('PHP extension: intl');
    }

    public function test_status_page_reports_a_stale_scheduler_without_exposing_paths(): void
    {
        config(['docket.scheduler.heartbeat_path' => $this->installState.'/missing-heartbeat']);

        $this->actingAs(User::factory()->create())
            ->get('/status')
            ->assertOk()
            ->assertSee('No scheduler heartbeat has been recorded')
            ->assertDontSee($this->installState);
    }

    public function test_backup_status_records_success_and_failure_without_the_exception_message(): void
    {
        Event::dispatch(new BackupWasSuccessful('offsite', 'backup.zip'));
        $this->assertNotEmpty(DB::table('settings')->where('key', 'system.backup.last_success')->value('value'));

        Event::dispatch(new BackupHasFailed(new \RuntimeException('private bucket credentials')));
        $failure = DB::table('settings')->where('key', 'system.backup.last_failure')->value('value');
        $this->assertNotEmpty($failure);
        $this->assertStringNotContainsString('private bucket credentials', (string) $failure);
    }
}
