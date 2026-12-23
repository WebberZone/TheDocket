<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\AiSettings;
use App\Services\Ai\ChatGpt\Account;
use App\Services\Ai\ChatGptAccount;
use App\Services\Ai\ChatGptBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

/**
 * Sign in with ChatGPT, against faked OpenAI replies only.
 *
 * @since 0.23.0
 */
class ChatGptTest extends TestCase
{
    use RefreshDatabase;

    private OpenSSLAsymmetricKey $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $this->key = $key;
    }

    /**
     * @since 0.23.0
     */
    public function test_signing_in_stores_tokens_encrypted_and_answers_from_the_stream(): void
    {
        $nonce = $this->start();
        $this->fakeOpenAi($this->idToken($nonce));

        $this->finish('http://evil.test/auth/callback?code=c&state=x')->assertSessionHasErrors('address', errorBag: 'connection-chatgpt');
        $this->finish($this->returnAddress())->assertSessionHasNoErrors();

        $stored = (string) json_encode(Setting::query()->get()->toArray());
        $this->assertStringNotContainsString('access-1', $stored);
        $this->assertStringNotContainsString('refresh-1', $stored);
        $this->get(route('settings.show', 'ai'))->assertOk()->assertSee('GPT Test')->assertSee('Choose a model')->assertDontSee('access-1')->assertDontSee('Hidden model');

        $this->put('/ai', ['provider' => 'chatgpt', 'model' => 'gpt-test'])->assertSessionHasNoErrors();
        $item = Item::factory()->create(['content_html' => '<p>Text</p>', 'content_text' => 'Text']);
        $this->post(route('items.ai.summary', $item))->assertSessionHas('status', 'Summary made.');
        $this->assertSame('From the plan.', $item->refresh()->ai_summary);

        Http::assertSent(function (Request $request): bool {
            $body = json_decode($request->body(), true);

            return $request->url() === 'https://api.openai.com/v1/responses' && $body['store'] === false && $body['stream'] === true
                && ! isset($body['temperature']) && ! isset($body['max_output_tokens']);
        });

        $this->post(route('items.ai.summary', $item), ['again' => '1'])->assertSessionHas('status', 'You have reached your ChatGPT plan\'s limit. See Usage in ChatGPT\'s settings.');
    }

    /**
     * @since 0.23.0
     */
    public function test_a_token_signed_by_another_key_is_refused(): void
    {
        $nonce = $this->start();
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($other);
        $this->fakeOpenAi($this->idToken($nonce, $other));

        $this->finish($this->returnAddress())->assertSessionHasErrors('address', errorBag: 'connection-chatgpt');

        $this->assertFalse($this->account()->connected());
    }

    /**
     * @since 0.23.0
     */
    public function test_refresh_rotates_the_token_and_only_a_final_refusal_signs_out(): void
    {
        $nonce = $this->start();
        $this->fakeOpenAi($this->idToken($nonce));
        $this->finish($this->returnAddress());

        $this->travel(56)->minutes();
        $this->assertSame('access-2', $this->account()->accessToken());
        $this->travel(56)->minutes();
        // An outage keeps the sign-in, and the token that still works.
        $this->assertSame('access-2', $this->account()->accessToken());
        $this->assertTrue($this->account()->connected());
        $this->travel(1)->minutes();
        $this->assertSame('Your ChatGPT sign-in expired. Sign in again.', rescue(fn () => $this->account()->accessToken(), fn (\Throwable $e) => $e->getMessage(), false));
        $this->assertFalse(app(AiSettings::class)->enabled());
        $this->assertTrue($this->account()->lapsed());
        Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'refresh_token=refresh-2'));
    }

    /**
     * @since 0.23.0
     */
    public function test_a_client_id_that_never_worked_is_forgotten_after_a_failed_exchange(): void
    {
        Http::fake(['auth.openai.com/api/accounts/oauth/token' => Http::response([], 503)]);
        $this->start();
        $this->finish($this->returnAddress())->assertSessionHasErrors('address', errorBag: 'connection-chatgpt');
        // start() asserts a fresh registration.
        $this->start();

        $store = app(ChatGptBridge::class);
        $store->write('client', ['client_id' => 'client-1', 'subject' => 'person-1']);
        $this->account()->disconnect();
        $this->post(route('ai.chatgpt.start'))->assertRedirect();
        parse_str((string) parse_url((string) session('chatgpt.authorize_url'), PHP_URL_QUERY), $query);
        $this->state = $query['state'];
        $this->finish($this->returnAddress())->assertSessionHasErrors('address', errorBag: 'connection-chatgpt');

        $this->assertSame('client-1', $store->read('client')['client_id'] ?? null);
    }

    /**
     * @since 0.23.0
     */
    public function test_a_hosted_docket_does_not_offer_it(): void
    {
        config(['docket.hosted' => true]);

        $this->get(route('settings.show', 'ai'))->assertOk()->assertDontSee('ChatGPT account');
        $this->post(route('ai.chatgpt.start'))->assertNotFound();
        $this->post(route('ai.chatgpt.finish'))->assertNotFound();
        $this->delete(route('ai.disconnect', 'chatgpt'))->assertNotFound();
    }

    /**
     * @since 0.23.0
     */
    public function test_disconnecting_still_revokes_when_discovery_fails(): void
    {
        Http::fake([
            'auth.openai.com/.well-known/openid-configuration' => Http::response([], 503),
            '*' => Http::response([]),
        ]);
        app(ChatGptBridge::class)->write('client', ['client_id' => 'client-1']);
        app(ChatGptBridge::class)->write('tokens', ['access_token' => 'a', 'refresh_token' => 'r', 'client_id' => 'client-1']);

        $this->account()->disconnect();

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://auth.openai.com/api/accounts/oauth/revoke');
    }

    private function account(): Account
    {
        return app(ChatGptAccount::class)->account();
    }

    private string $state = '';

    private function start(): string
    {
        $this->post(route('ai.chatgpt.start'))->assertRedirect();
        parse_str((string) parse_url((string) session('chatgpt.authorize_url'), PHP_URL_QUERY), $query);
        $this->assertSame('dynamic_agent_client', $query['client_id']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertStringStartsWith('Docket (', $query['agent_name_hint']);
        $this->state = $query['state'];

        return $query['nonce'];
    }

    private function returnAddress(): string
    {
        return Account::REDIRECT_URI.'?code=the-code&client_id=client-1&state='.$this->state;
    }

    private function finish(string $address): TestResponse
    {
        return $this->post(route('ai.chatgpt.finish'), ['secret' => ['address' => $address]]);
    }

    private function idToken(string $nonce, ?OpenSSLAsymmetricKey $signer = null): string
    {
        $part = fn (array $data): string => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');
        $data = $part(['alg' => 'RS256', 'kid' => 'k1']).'.'.$part(['iss' => 'https://auth.openai.com', 'aud' => ['client-1'], 'exp' => time() + 3600, 'nonce' => $nonce, 'sub' => 'person-1']);
        openssl_sign($data, $signature, $signer ?? $this->key, OPENSSL_ALGO_SHA256);

        return $data.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }

    private function fakeOpenAi(string $idToken): void
    {
        $rsa = openssl_pkey_get_details($this->key)['rsa'];
        $encode = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $tokens = fn (int $n): array => ['access_token' => "access-{$n}", 'refresh_token' => "refresh-{$n}", 'expires_in' => 3600, 'scope' => 'openid chatgpt.tokens.use.direct', 'id_token' => $idToken];
        $stream = 'data: {"type":"response.output_item.done","item":{"content":[{"type":"output_text","text":"From the plan."}]}}'."\n\n"
            .'data: {"type":"response.completed","response":{"output":[]}}'."\n\n";

        Http::fake([
            'auth.openai.com/.well-known/openid-configuration' => Http::response(['jwks_uri' => 'https://auth.openai.com/keys']),
            'auth.openai.com/keys' => Http::response(['keys' => [['kid' => 'k1', 'kty' => 'RSA', 'n' => $encode($rsa['n']), 'e' => $encode($rsa['e'])]]]),
            'auth.openai.com/api/accounts/oauth/token' => Http::sequence()->push($tokens(1))->push($tokens(2))->push([], 503)->push(['error' => 'refresh_token_reused'], 400),
            'api.openai.com/v1/models' => Http::response(['models' => [['slug' => 'gpt-test', 'display_name' => 'GPT Test', 'visibility' => 'list'], ['slug' => 'gpt-hidden', 'display_name' => 'Hidden model', 'visibility' => 'hide']]]),
            'api.openai.com/v1/responses' => Http::sequence()->push($stream)->push(['error' => ['code' => 'subscription_sharing_usage_limit_exceeded']], 429),
        ]);
    }
}
