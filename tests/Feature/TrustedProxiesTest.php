<?php

namespace Tests\Feature;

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

    public function test_the_behind_cloudflare_setting_is_ignored_when_hosted(): void
    {
        config(['trustedproxy.proxies' => null, 'docket.hosted' => true]);
        settings()->set('network.behind_cloudflare', true);

        $this->probe('172.70.1.1')
            ->assertJson(['ip' => '172.70.1.1', 'secure' => false]);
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
            ->getJson('http://localhost/__proxy-probe');
    }
}
