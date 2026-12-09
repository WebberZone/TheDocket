<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/__proxy-probe', fn (Request $request) => [
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
            'host' => $request->getHost(),
        ]);
    }

    protected function tearDown(): void
    {
        putenv('DOCKET_TRUSTED_PROXIES');

        parent::tearDown();
    }

    public function test_untrusted_proxy_headers_are_ignored_by_default(): void
    {
        config(['trustedproxy.proxies' => null]);

        $this->probe('172.70.1.1')
            ->assertJson(['ip' => '172.70.1.1', 'secure' => false, 'host' => 'localhost']);
    }

    public function test_cloudflare_edges_pass_through_the_visitor_address_and_scheme(): void
    {
        config(['trustedproxy.proxies' => $this->configWith('cloudflare')]);

        $this->probe('172.70.1.1')
            ->assertJson(['ip' => '203.0.113.9', 'secure' => true]);
    }

    public function test_forwarded_host_is_never_trusted_even_from_a_trusted_proxy(): void
    {
        config(['trustedproxy.proxies' => $this->configWith('cloudflare')]);

        $this->probe('172.70.1.1')->assertJson(['host' => 'localhost']);
    }

    public function test_a_spoofed_forwarded_for_from_an_untrusted_address_is_ignored(): void
    {
        config(['trustedproxy.proxies' => $this->configWith('cloudflare')]);

        // Not a Cloudflare edge: its headers are the visitor's own claims.
        $this->probe('198.51.100.20')
            ->assertJson(['ip' => '198.51.100.20', 'secure' => false]);
    }

    public function test_the_behind_cloudflare_setting_trusts_cloudflare_edges(): void
    {
        config(['trustedproxy.proxies' => null]);
        settings()->set('network.behind_cloudflare', true);

        $this->probe('172.70.1.1')
            ->assertJson(['ip' => '203.0.113.9', 'secure' => true, 'host' => 'localhost']);
    }

    public function test_the_behind_cloudflare_setting_still_ignores_other_addresses(): void
    {
        config(['trustedproxy.proxies' => null]);
        settings()->set('network.behind_cloudflare', true);

        $this->probe('198.51.100.20')
            ->assertJson(['ip' => '198.51.100.20', 'secure' => false]);
    }

    public function test_with_the_setting_off_cloudflare_edges_are_not_trusted(): void
    {
        config(['trustedproxy.proxies' => null]);

        $this->probe('172.70.1.1')->assertJson(['ip' => '172.70.1.1']);
    }

    public function test_settings_points_out_an_unconfigured_cloudflare_proxy(): void
    {
        config(['trustedproxy.proxies' => null]);
        $user = User::factory()->create();
        $notice = 'Docket is being reached through Cloudflare.';

        $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '172.70.1.1'])
            ->get('/settings')->assertOk()->assertSee($notice);

        $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->get('/settings')->assertOk()->assertDontSee($notice);

        settings()->set('network.behind_cloudflare', true);

        $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '172.70.1.1'])
            ->get('/settings')->assertOk()->assertDontSee($notice);
    }

    public function test_the_setting_accepts_cloudflare_combined_with_explicit_addresses(): void
    {
        $proxies = $this->configWith('cloudflare, 10.0.0.1');

        $this->assertContains('173.245.48.0/20', $proxies);
        $this->assertContains('2606:4700::/32', $proxies);
        $this->assertContains('10.0.0.1', $proxies);
        $this->assertSame('*', $this->configWith('*'));
        $this->assertNull($this->configWith(''));
    }

    /**
     * @return array<int, string>|string|null
     */
    private function configWith(string $value): array|string|null
    {
        putenv('DOCKET_TRUSTED_PROXIES='.$value);

        return (require config_path('trustedproxy.php'))['proxies'];
    }

    private function probe(string $remoteAddress): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $remoteAddress])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.9',
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'evil.example',
            ])
            ->getJson('/__proxy-probe');
    }
}
