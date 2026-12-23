<?php

namespace Tests\Feature;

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
