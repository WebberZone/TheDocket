<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GitHubReleaseUpdater;
use App\Services\UpdateProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use Tests\TestCase;

class UpdateProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_run_can_be_claimed_only_once(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');

        $this->assertFalse($progress->claim(str_repeat('a', 40)));
        $this->assertTrue($progress->claim($token));
        $this->assertFalse((new UpdateProgress())->claim($token));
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
        $this->withoutVite();
        $this->assertSame(0, Artisan::call('down', ['--render' => 'maintenance']));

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

    public function test_the_update_runs_as_two_requests_that_each_claim_their_half_once(): void
    {
        $progress = new UpdateProgress();
        $token = $progress->begin('0.20.2');

        $updater = Mockery::mock(GitHubReleaseUpdater::class);
        $updater->shouldReceive('prepare')->once()->with('0.20.2', Mockery::type(UpdateProgress::class))
            ->andReturnUsing(fn (string $version, UpdateProgress $run) => $run->prepared());
        $updater->shouldReceive('resume')->once()->with(Mockery::type(UpdateProgress::class))
            ->andReturnUsing(fn (UpdateProgress $run) => $run->succeed());
        $this->app->instance(GitHubReleaseUpdater::class, $updater);

        $this->postJson('/tools/updates/run/'.$token.'/finish')->assertStatus(409);
        $this->postJson('/tools/updates/run/'.$token.'/start')->assertOk()->assertJsonPath('state', 'prepared');
        $this->postJson('/tools/updates/run/'.$token.'/start')->assertStatus(409);
        $this->postJson('/tools/updates/run/'.$token.'/finish')->assertOk()->assertJsonPath('state', 'succeeded');
        $this->postJson('/tools/updates/run/'.$token.'/finish')->assertStatus(409);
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

        $updater->shouldNotReceive('check');
        $this->post('/tools/updates/check')->assertRedirect('/tools/updates/progress');
    }
}
