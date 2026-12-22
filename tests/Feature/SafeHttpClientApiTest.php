<?php

namespace Tests\Feature;

use App\Services\Fetching\HostResolver;
use App\Services\Fetching\SafeHttpClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeHostResolver;
use Tests\TestCase;

/**
 * Requests to an outside service carry credentials, so they go to one address
 * only.
 *
 * @since 0.23.0
 */
class SafeHttpClientApiTest extends TestCase
{
    /**
     * @since 0.23.0
     */
    public function test_an_api_request_sends_what_it_is_given_and_follows_no_redirect(): void
    {
        $dns = new FakeHostResolver();
        $dns->set('api.example.com', '93.184.216.34');
        $this->app->instance(HostResolver::class, $dns);
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://elsewhere.example.com/'])]);

        $response = app(SafeHttpClient::class)->api('POST', 'https://api.example.com/token', ['Authorization' => 'Bearer secret'], 'a=1', 'application/x-www-form-urlencoded', 'text/event-stream');

        $this->assertSame(302, $response->status);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->body() === 'a=1'
            && $request->header('Content-Type') === ['application/x-www-form-urlencoded']
            && $request->header('Accept') === ['text/event-stream']);
    }
}
