<?php

namespace Tests\Feature;

use App\Enums\FetchStatus;
use App\Enums\SettingsSection;
use App\Http\Controllers\WebCronController;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\Installer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebCronTest extends TestCase
{
    use RefreshDatabase;

    private string $heartbeatDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->heartbeatDir = sys_get_temp_dir().'/docket-webcron-hb-'.Str::random(8);
        config(['docket.scheduler.heartbeat_path' => $this->heartbeatDir.'/heartbeat']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->heartbeatDir);

        parent::tearDown();
    }

    private function cronUrl(): string
    {
        return '/api/cron/'.app(Installer::class)->cronToken();
    }

    public function test_a_wrong_token_gets_a_404(): void
    {
        $this->get('/api/cron/not-the-token')->assertNotFound();
    }

    public function test_the_route_404s_before_installation(): void
    {
        // No installed marker, no account: the URL stays secret.
        $this->get($this->cronUrl())->assertNotFound();
    }

    public function test_the_web_cron_drains_the_queue_inline(): void
    {
        app(Installer::class)->markInstalled();
        config(['queue.default' => 'database']);

        Http::fake([
            'example.com/*' => Http::response(
                (string) file_get_contents(base_path('tests/Fixtures/article.html')),
                200,
                ['Content-Type' => 'text/html; charset=utf-8']
            ),
        ]);

        $item = Item::factory()->create(['url' => 'https://example.com/article']);
        FetchItemContent::dispatch($item);
        $this->assertSame(FetchStatus::Pending, $item->fresh()->fetch_status);

        $this->get($this->cronUrl())->assertOk();

        $item->refresh();
        $this->assertSame(FetchStatus::Fetched, $item->fetch_status, (string) $item->fetch_error);
    }

    public function test_the_lock_outlives_the_longest_run(): void
    {
        $fetchTimeout = (new FetchItemContent(Item::factory()->make()))->timeout;

        // The queue lock covers the drain window and its longest fetch.
        $this->assertGreaterThan(
            WebCronController::MAX_DRAIN_SECONDS + $fetchTimeout,
            WebCronController::LOCK_SECONDS
        );
    }

    public function test_regenerating_the_token_invalidates_the_old_url(): void
    {
        app(Installer::class)->markInstalled();
        $user = User::factory()->create();

        $old = $this->cronUrl();

        $this->actingAs($user)
            ->post('/settings/cron-token')
            ->assertRedirect(route('settings.show', SettingsSection::Server));

        $new = $this->cronUrl();
        $this->assertNotSame($old, $new);

        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk();
    }
}
