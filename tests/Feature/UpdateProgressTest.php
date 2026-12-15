<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GitHubReleaseUpdater;
use App\Services\UpdateLauncher;
use App\Services\UpdateProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class UpdateProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_run_moves_through_its_steps_and_succeeds(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');

        $this->assertSame('queued', $progress->forToken($token)['state']);
        $this->assertTrue($progress->claim($token));

        $progress->step('download');
        $steps = collect($progress->forToken($token)['steps'])->pluck('status', 'key');
        $this->assertSame('done', $steps['check']);
        $this->assertSame('running', $steps['download']);
        $this->assertSame('pending', $steps['verify']);

        $progress->succeed();
        $run = $progress->forToken($token);
        $this->assertSame('succeeded', $run['state']);
        $this->assertSame(['done'], collect($run['steps'])->pluck('status')->unique()->all());
    }

    public function test_a_failure_marks_the_running_step_and_records_the_rollback_once(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');
        $progress->claim($token);
        $progress->step('health');

        $progress->fail('Health check failed.', 'restored');
        $progress->fail('A later, vaguer message.');

        $run = $progress->forToken($token);
        $this->assertSame('failed', $run['state']);
        $this->assertSame('Health check failed.', $run['error']);
        $this->assertSame('restored', $run['rollback']);
        $this->assertSame('failed', collect($run['steps'])->firstWhere('key', 'health')['status']);
    }

    public function test_a_run_can_be_claimed_once_and_a_withdrawn_run_never(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');

        $this->assertFalse($progress->claim(str_repeat('a', 40)));
        $this->assertTrue($progress->claim($token));
        $this->assertFalse((new UpdateProgress())->claim($token));

        $withdrawn = $progress->begin('0.20.2');
        $progress->abandon($withdrawn);
        $this->assertFalse($progress->claim($withdrawn));
        $this->assertFalse($progress->waitForClaim($withdrawn, 0));
        $this->assertFalse($progress->isActive());

        $failedFast = $progress->begin('0.20.2');
        $progress->claim($failedFast);
        $progress->fail('Not a release installation.');
        $this->assertTrue($progress->waitForClaim($failedFast, 0));
    }

    public function test_a_run_that_stops_reporting_reads_as_failed(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');
        $progress->claim($token);

        $run = json_decode((string) file_get_contents($progress->path()), true);
        $run['updated_at'] = time() - 4000;
        file_put_contents($progress->path(), json_encode($run));

        $this->assertFalse($progress->isActive());
        $this->assertSame('failed', $progress->forToken($token)['state']);
    }

    public function test_the_status_endpoint_needs_the_run_token_and_no_login(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');
        $progress->claim($token);
        $progress->step('download');

        $this->getJson('/tools/updates/status/'.$token)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('state', 'running')
            ->assertJsonPath('step', 'download');

        $this->getJson('/tools/updates/status/'.str_repeat('b', 40))->assertNotFound();
        $this->getJson('/tools/updates/status/not-a-token')->assertNotFound();
    }

    public function test_the_status_endpoint_still_answers_in_maintenance_mode(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');
        $progress->claim($token);

        $original = storage_path();
        $storage = sys_get_temp_dir().'/docket-maintenance-'.bin2hex(random_bytes(6));
        mkdir($storage.'/framework', 0755, true);
        app()->useStoragePath($storage);
        Artisan::call('down');

        try {
            $this->getJson('/tools/updates/status/'.$token)->assertOk()->assertJsonPath('state', 'running');
            $this->get('/login')->assertStatus(503);
        } finally {
            Artisan::call('up');
            app()->useStoragePath($original);
            @rmdir($storage.'/framework');
            @rmdir($storage);
        }
    }

    public function test_installing_in_the_background_shows_the_progress_screen(): void
    {
        $launcher = Mockery::mock(UpdateLauncher::class);
        $launcher->shouldReceive('available')->andReturn(true);
        $launcher->shouldReceive('launch')->once()->andReturnUsing(function (string $version, string $token): bool {
            $this->assertSame('0.20.2', $version);

            return (new UpdateProgress())->claim($token);
        });
        $this->app->instance(UpdateLauncher::class, $launcher);
        $updater = Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldNotReceive('install');
        $this->app->instance(GitHubReleaseUpdater::class, $updater);

        $response = $this->actingAs(User::factory()->create())
            ->post('/tools/updates/install', ['version' => '0.20.2'])
            ->assertOk()
            ->assertSee('Installing Docket 0.20.2')
            ->assertSee('data-update-progress="/tools/updates/status/', false)
            ->assertSee('Downloading the update');

        $token = (new UpdateProgress())->read()['token'];
        $response->assertSee('/tools/updates/status/'.$token, false);
    }

    public function test_a_launcher_that_never_starts_falls_back_to_updating_in_the_request(): void
    {
        $launcher = Mockery::mock(UpdateLauncher::class);
        $launcher->shouldReceive('available')->andReturn(true);
        $launcher->shouldReceive('launch')->once()->andReturn(false);
        $this->app->instance(UpdateLauncher::class, $launcher);

        $withdrawn = null;
        $updater = Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldReceive('install')->once()->with('0.20.2', Mockery::type(UpdateProgress::class))
            ->andReturnUsing(function () use (&$withdrawn): void {
                $withdrawn = (new UpdateProgress())->read()['state'];
            });
        $this->app->instance(GitHubReleaseUpdater::class, $updater);

        $this->actingAs(User::factory()->create())
            ->post('/tools/updates/install', ['version' => '0.20.2'])
            ->assertRedirect('/tools')
            ->assertSessionHas('status');

        $this->assertSame('running', $withdrawn);
    }

    public function test_a_second_install_while_one_is_running_opens_its_progress_screen(): void
    {
        $progress = new UpdateProgress();
        $progress->claim($progress->begin('0.20.2'));

        $updater = Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldNotReceive('install');
        $this->app->instance(GitHubReleaseUpdater::class, $updater);

        $this->actingAs(User::factory()->create())
            ->post('/tools/updates/install', ['version' => '0.20.2'])
            ->assertOk()
            ->assertSee('Installing Docket 0.20.2');
    }

    public function test_a_failed_inline_update_reports_one_error_and_records_it(): void
    {
        $updater = Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldReceive('install')->once()->andThrow(new RuntimeException('Disk is full.'));
        $this->app->instance(GitHubReleaseUpdater::class, $updater);

        $this->actingAs(User::factory()->create())
            ->post('/tools/updates/install', ['version' => '0.20.2'])
            ->assertRedirect('/tools')
            ->assertSessionHas('release_update_error', 'Disk is full.');

        $this->assertSame('failed', (new UpdateProgress())->read()['state']);
    }

    public function test_the_finished_address_reports_the_outcome_once_on_tools(): void
    {
        $user = User::factory()->create();
        $progress = new UpdateProgress();
        $progress->claim($progress->begin('0.20.2'));
        $progress->succeed();

        $this->actingAs($user)->get('/tools/updates/finished')
            ->assertRedirect('/tools')
            ->assertSessionHas('status');

        $failing = new UpdateProgress();
        $failing->claim($failing->begin('0.20.2'));
        $failing->fail('Migrations failed.', 'restored');

        $this->actingAs($user)->get('/tools/updates/finished')
            ->assertRedirect('/tools')
            ->assertSessionHas('release_update_error', 'Migrations failed.');
    }

    public function test_the_tools_page_shows_the_update_notice_once(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->withSession(['status' => 'Docket was updated successfully.'])
            ->get('/tools')
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, 'Docket was updated successfully.'));
    }

    public function test_the_update_command_claims_its_run_and_reports_failures(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');

        $updater = Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldReceive('install')->once()->with('0.20.2', Mockery::type(UpdateProgress::class))
            ->andThrow(new RuntimeException('Checksum mismatch.'));
        $this->app->instance(GitHubReleaseUpdater::class, $updater);

        $this->artisan('docket:update', ['version' => '0.20.2', '--token' => $token])->assertFailed();

        $run = $progress->forToken($token);
        $this->assertSame('failed', $run['state']);
        $this->assertSame('Checksum mismatch.', $run['error']);
    }

    public function test_the_update_command_refuses_a_withdrawn_run_and_bad_input(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');
        $progress->abandon($token);

        $updater = Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldNotReceive('install');
        $this->app->instance(GitHubReleaseUpdater::class, $updater);

        $this->artisan('docket:update', ['version' => '0.20.2', '--token' => $token])->assertFailed();
        $this->artisan('docket:update', ['version' => '0.20.2-beta'])->assertFailed();
        $this->artisan('docket:update', ['version' => '0.20.2', '--token' => 'nope'])->assertFailed();
    }
}
