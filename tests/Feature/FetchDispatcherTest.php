<?php

namespace Tests\Feature;

use App\Enums\FetchStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\FetchDispatcher;
use App\Services\SchedulerHeartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class FetchDispatcherTest extends TestCase
{
    use RefreshDatabase;

    private string $heartbeatDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->heartbeatDir = sys_get_temp_dir().'/docket-dispatch-hb-'.Str::random(8);
        config(['docket.scheduler.heartbeat_path' => $this->heartbeatDir.'/heartbeat']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->heartbeatDir);

        parent::tearDown();
    }

    public function test_a_sync_queue_dispatches_the_job_inline(): void
    {
        config(['queue.default' => 'sync']);
        Queue::fake();

        app(FetchDispatcher::class)->dispatch(Item::factory()->create());

        Queue::assertPushed(FetchItemContent::class);
    }

    public function test_a_healthy_scheduler_means_the_job_is_queued(): void
    {
        config(['queue.default' => 'database']);
        Bus::fake();
        app(SchedulerHeartbeat::class)->beat();

        app(FetchDispatcher::class)->dispatch(Item::factory()->create());

        Bus::assertDispatched(FetchItemContent::class);
        Bus::assertNotDispatchedAfterResponse(FetchItemContent::class);
    }

    public function test_a_dead_cron_over_http_runs_the_fetch_after_the_response(): void
    {
        config(['queue.default' => 'database']);
        Bus::fake();

        // PHPUnit itself runs in the console; pretend to be the web SAPI.
        $console = new \ReflectionProperty($this->app, 'isRunningInConsole');
        $console->setValue($this->app, false);

        // With the fake web SAPI, CSRF applies again — send a real token.
        $this->actingAs(User::factory()->create())
            ->withSession(['_token' => 'test-token'])
            ->post('/items', ['url' => 'https://example.com/article', '_token' => 'test-token'])
            ->assertRedirect();

        Bus::assertDispatchedAfterResponse(FetchItemContent::class);
        Bus::assertNotDispatchedSync(FetchItemContent::class);
    }

    public function test_bulk_fetch_again_on_the_sync_queue_defers_fetches_instead_of_running_them_inline(): void
    {
        // Not faked: on sync a normal dispatch would fetch each page right
        // here, and the test environment refuses stray HTTP requests.
        $this->assertSame('sync', config('queue.default'));
        $items = Item::factory()->count(3)->failed()->create();

        $this->actingAs(User::factory()->create())
            ->withSession(['_token' => 'test-token'])
            ->from('/unread')
            ->post('/items/bulk', ['action' => 'retry', 'ids' => $items->pluck('id')->all(), '_token' => 'test-token'])
            ->assertRedirect('/unread')
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'Fetching is deferred'));

        $this->assertSame(3, DB::table('jobs')->where('payload', 'like', '%FetchItemContent%')->count());
        $this->assertSame(3, Item::query()->where('fetch_status', FetchStatus::Pending)->whereNull('fetched_at')->count());
    }

    public function test_bulk_fetch_again_is_queued_spaced_out_even_with_a_dead_cron_over_http(): void
    {
        config(['queue.default' => 'database']);
        Bus::fake();
        settings()->set('import.spacing_seconds', 10);
        $items = Item::factory()->count(3)->failed()->create();

        $console = new \ReflectionProperty($this->app, 'isRunningInConsole');
        $console->setValue($this->app, false);

        $this->actingAs(User::factory()->create())
            ->withSession(['_token' => 'test-token'])
            ->from('/unread')
            ->post('/items/bulk', ['action' => 'retry', 'ids' => $items->pluck('id')->all(), '_token' => 'test-token'])
            ->assertRedirect('/unread')
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'The scheduler is not running'));

        Bus::assertDispatchedTimes(FetchItemContent::class, 3);
        Bus::assertNotDispatchedAfterResponse(FetchItemContent::class);
        Bus::assertNotDispatchedSync(FetchItemContent::class);

        $delays = [];
        Bus::assertDispatched(FetchItemContent::class, function (FetchItemContent $job) use (&$delays): bool {
            $delays[] = (int) round(now()->diffInSeconds($job->delay));

            return true;
        });
        sort($delays);
        $this->assertSame([0, 10, 20], $delays);
    }

    public function test_a_dead_cron_in_console_runs_the_fetch_inline(): void
    {
        config(['queue.default' => 'database']);
        Bus::fake();

        // runningInConsole() is true under the test runner.
        app(FetchDispatcher::class)->dispatch(Item::factory()->create());

        Bus::assertDispatchedSync(FetchItemContent::class);
        Bus::assertNotDispatchedAfterResponse(FetchItemContent::class);
    }
}
