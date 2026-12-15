<?php

namespace Tests;

use App\Services\Fetching\HostResolver;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\FakeHostResolver;

abstract class TestCase extends BaseTestCase
{
    protected FakeHostResolver $dns;

    /**
     * Per-test installer state (marker, lock), so no test sees
     * another's installation and none touches storage/app/install.
     */
    protected string $installState;

    /** Where the update screen's progress file lives for this test. */
    protected string $updateProgressDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        // No test talks to the network: every hostname resolves through a
        // fixed map (public by default), and any HTTP request without a
        // matching Http::fake() fails loudly.
        $this->dns = new FakeHostResolver();
        $this->app->instance(HostResolver::class, $this->dns);

        Http::preventStrayRequests();

        $this->installState = sys_get_temp_dir().'/docket-install-state-'.Str::random(10);
        config(['docket.install.state_path' => $this->installState]);

        $this->updateProgressDirectory = sys_get_temp_dir().'/docket-update-progress-'.Str::random(10);
        config(['docket.updates.progress_file' => $this->updateProgressDirectory.'/progress.json']);
    }

    /**
     * Signed in as someone who confirmed their password moments ago, so
     * tests of the settings, tools and export pages reach them. Tests of
     * the confirmation itself sign in with be() instead.
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->withSession(['auth.password_confirmed_at' => time()]);

        return parent::actingAs($user, $guard);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->installState);
        File::deleteDirectory($this->updateProgressDirectory);

        parent::tearDown();
    }
}
