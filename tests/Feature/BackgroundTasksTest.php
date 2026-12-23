<?php

namespace Tests\Feature;

use App\Services\Installer;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackgroundTasksTest extends TestCase
{
    use RefreshDatabase;

    private string $heartbeatDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->heartbeatDir = sys_get_temp_dir().'/docket-heartbeat-'.Str::random(8);
        config(['docket.scheduler.heartbeat_path' => $this->heartbeatDir.'/heartbeat']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->heartbeatDir);

        parent::tearDown();
    }

    /**
     * routes/console.php registers its events when it is evaluated, so the
     * tests re-run it against a fresh Schedule instance after flipping the
     * config — the file may have been loaded at boot, before the test ran.
     *
     * @return Event[]
     */
    private function scheduledEvents(bool $viaScheduler, bool $installed = true): array
    {
        config(['docket.queue.via_scheduler' => $viaScheduler]);

        if ($installed) {
            app(Installer::class)->markInstalled();
        }
        // Both the container singleton and the facade's cached resolution.
        $this->app->forgetInstance(Schedule::class);
        \Illuminate\Support\Facades\Schedule::clearResolvedInstances();
        require base_path('routes/console.php');

        return app(Schedule::class)->events();
    }

    public function test_queue_and_backup_events_wait_for_the_installed_marker(): void
    {
        config([
            'filesystems.disks.offsite.bucket' => 'bucket',
            'filesystems.disks.offsite.key' => 'key',
            'filesystems.disks.offsite.secret' => 'secret',
        ]);
        // Before installation there is no database or .env, so only the
        // heartbeat may be scheduled.
        $events = collect($this->scheduledEvents(true, installed: false));

        $this->assertFalse(
            $events->contains(fn ($event): bool => is_string($event->command) && str_contains($event->command, 'queue:work')),
        );
        $this->assertFalse(
            $events->contains(fn ($event): bool => is_string($event->command) && str_contains($event->command, 'backup:')),
        );
        $this->assertTrue(
            $events->contains(fn ($event): bool => $event instanceof CallbackEvent),
            'The heartbeat must beat even before installation.'
        );
        $this->assertFalse($events->contains(fn ($event): bool => $event->description === 'docket:empty-trash'));

        // Once the marker exists they register.
        $events = collect($this->scheduledEvents(true, installed: true));

        $this->assertTrue(
            $events->contains(fn ($event): bool => is_string($event->command) && str_contains($event->command, 'queue:work')),
        );
        $this->assertTrue(
            $events->contains(fn ($event): bool => is_string($event->command) && str_contains($event->command, 'backup:run')),
        );
        $this->assertTrue($events->contains(fn ($event): bool => $event->description === 'docket:empty-trash'));
    }

    public function test_the_scheduler_runs_queue_work_and_the_heartbeat_when_via_scheduler(): void
    {
        $events = collect($this->scheduledEvents(true));

        $this->assertTrue(
            $events->contains(fn ($event): bool => is_string($event->command) && str_contains($event->command, 'queue:work')),
            'No scheduled queue:work event found.'
        );

        $this->assertTrue(
            $events->contains(fn ($event): bool => $event instanceof CallbackEvent),
            'No scheduled heartbeat callback found.'
        );
    }
}
