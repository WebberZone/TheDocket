<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
