<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Models\User;
use App\Services\ExtensionPairing;
use App\Services\Features;
use App\Services\Hooks;
use App\Services\Settings;
use App\Services\UrlNormaliser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Connecting an AI assistant, and what it may read over MCP.
 *
 * @since 0.24.0
 */
class AssistantTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    private const VERIFIER = 'verifier-verifier-verifier-verifier-verifier';

    private User $user;

    /**
     * @since 0.24.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        app(Features::class)->set(Feature::Assistants, true);
        $this->user = User::factory()->create();
    }

    /**
     * @since 0.24.0
     *
     * @return array<string, string>
     */
    private function request(string $redirect = self::REDIRECT, string $client = 'claude'): array
    {
        return [
            'response_type' => 'code',
            'client_id' => $client,
            'redirect_uri' => $redirect,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'state' => 'state.value/1',
            'resource' => url('/api/mcp'),
        ];
    }

    /**
     * @since 0.24.0
     */
    private function code(array $grant = []): string
    {
        $location = (string) $this->actingAs($this->user)->post('/assistants/authorize', $grant + $this->request() + ['allow' => '1'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::REDIRECT.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $answer);
        $this->assertSame(['state.value/1', url('/')], [$answer['state'], $answer['iss']]);

        return $answer['code'];
    }

    /**
     * @since 0.24.0
     */
    private function exchange(string $code, string $verifier = self::VERIFIER, string $redirect = self::REDIRECT): TestResponse
    {
        Auth::forgetGuards();

        return $this->post('/api/assistants/token', ['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => $redirect]);
    }

    /**
     * @since 0.24.0
     *
     * @param  array<string, mixed>  $params
     */
    private function mcp(string $token, string $method, array $params = []): TestResponse
    {
        Auth::forgetGuards();

        return $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method] + ($params === [] ? [] : ['params' => $params]));
    }

    /**
     * @since 0.24.0
     */
    public function test_an_assistant_signs_in_and_then_searches_and_reads_the_library(): void
    {
        $item = Item::factory()->fetched('Sourdough needs a lively starter.')->create(['title' => 'Bread', 'note' => 'Try on Sunday']);
        $item->attachTagNames(['recipes']);
        $item->addHighlight(['quote' => 'lively starter']);
        $trashed = Item::factory()->fetched('Old sourdough.')->create();
        $trashed->delete();

        $server = $this->getJson('/.well-known/oauth-protected-resource/api/mcp')->assertOk()->json('authorization_servers.0');
        $metadata = $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonPath('issuer', $server)->json();
        $this->postJson($metadata['registration_endpoint'], ['redirect_uris' => [self::REDIRECT]])->assertCreated()->assertJsonPath('client_id', 'claude');

        $this->exchange($this->code(), 'another-verifier-another-verifier-another-v')->assertBadRequest()->assertExactJson(['error' => 'invalid_grant']);
        $code = $this->code();
        Auth::forgetGuards();
        $this->post('/api/assistants/token', ['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => self::VERIFIER, 'redirect_uri' => self::REDIRECT, 'client_id' => 'chatgpt', 'resource' => url('/api/mcp')])->assertBadRequest()->assertJsonPath('error', 'invalid_grant');

        $code = $this->code();
        $grant = $this->exchange($code)->assertOk()->assertJsonPath('scope', 'library:read')->assertJsonPath('token_type', 'Bearer')->json();
        $token = $grant['access_token'];
        $this->exchange($code)->assertBadRequest()->assertExactJson(['error' => 'invalid_grant']);
        $this->assertSame(['library:read'], $this->user->tokens()->sole()->abilities);
        $this->actingAs($this->user)->get('/settings/assistants')->assertOk()->assertSee(url('/api/mcp'));
        $this->get('/settings/security')->assertOk()->assertViewHas('extensions', fn ($tokens): bool => $tokens->pluck('name')->all() === ['Claude']);

        $this->mcp($token, 'initialize', ['protocolVersion' => '2025-06-18'])->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->mcp($token, 'tools/list')->assertOk()->assertJsonCount(4, 'result.tools');
        // Discovery and subsequent calls over the current stateless protocol, using the same token.
        $modern = function (string $method, array $params = []) use ($token): TestResponse {
            Auth::forgetGuards();
            $headers = ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => $method];
            if (isset($params['name'])) {
                $headers['Mcp-Name'] = $params['name'];
            }

            return $this->withToken($token)->postJson('/api/mcp', [
                'jsonrpc' => '2.0', 'id' => 2, 'method' => $method, 'params' => $params + ['_meta' => [
                    'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
                    'io.modelcontextprotocol/clientCapabilities' => (object) [],
                ]],
            ], $headers);
        };
        $modern('server/discover')->assertOk()->assertJsonPath('result.supportedVersions.0', '2026-07-28');
        $modern('tools/list')->assertOk()->assertJsonCount(4, 'result.tools')->assertJsonPath('result.tools.0.outputSchema.properties.results.type', 'array');
        $modern('tools/call', ['name' => 'fetch', 'arguments' => ['id' => (string) $item->id]])
            ->assertOk()->assertJsonPath('result.structuredContent.text', 'Sourdough needs a lively starter.');

        $this->mcp($token, 'tools/call', ['name' => 'search', 'arguments' => ['query' => "sour\0dough"]])->assertOk();
        $this->mcp($token, 'tools/call', ['name' => 'search', 'arguments' => ['query' => 'sourdough #recipes']])
            ->assertJsonCount(1, 'result.structuredContent.results')
            ->assertJsonPath('result.structuredContent.results.0.id', (string) $item->id);
        $this->mcp($token, 'tools/call', ['name' => 'fetch', 'arguments' => ['id' => (string) $item->id]])
            ->assertJsonPath('result.structuredContent.text', 'Sourdough needs a lively starter.')
            ->assertJsonPath('result.structuredContent.metadata.note', 'Try on Sunday')
            ->assertJsonPath('result.structuredContent.metadata.highlights.0.quote', 'lively starter');
        $this->mcp($token, 'tools/call', ['name' => 'fetch', 'arguments' => ['id' => (string) $trashed->id]])->assertJsonPath('result.isError', true);
        $this->mcp($token, 'tools/call', ['name' => 'list_links', 'arguments' => ['view' => 'all']])->assertJsonCount(1, 'result.structuredContent.results');
        $this->mcp($token, 'tools/call', ['name' => 'list_tags_and_lists'])->assertJsonPath('result.structuredContent.tags.0.links', 1);

        $refresh = fn (string $credential, array $fields = []): TestResponse => $this->post('/api/assistants/token', $fields + ['grant_type' => 'refresh_token', 'refresh_token' => $credential, 'client_id' => 'claude']);
        Auth::forgetGuards();
        $this->travel(61)->minutes();
        $this->mcp($token, 'tools/list')->assertUnauthorized();
        $refresh($grant['refresh_token'], ['client_id' => 'chatgpt'])->assertBadRequest();
        $refresh($grant['refresh_token'], ['resource' => 'https://other.example/mcp'])->assertBadRequest();
        $renewed = $refresh($grant['refresh_token'])->assertOk()->assertJsonPath('scope', 'library:read')->json();
        $this->assertNotSame($grant['refresh_token'], $renewed['refresh_token']);
        $this->assertSame(1, $this->user->tokens()->count());
        $this->mcp($renewed['access_token'], 'tools/list')->assertOk()->assertJsonCount(4, 'result.tools');
        $this->actingAs($this->user)->get('/settings/security')->assertOk()->assertViewHas('extensions', fn ($tokens): bool => $tokens->sole()->getAttribute('connection_expires_at') === null);
        Auth::forgetGuards();
        $refresh($grant['refresh_token'])->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
        $this->mcp($renewed['access_token'], 'tools/list')->assertUnauthorized();
        $refresh($renewed['refresh_token'])->assertBadRequest();
        $this->assertDatabaseCount('assistant_refresh_tokens', 0);
        $this->travelBack();
    }

    /**
     * @since 0.25.0
     */
    public function test_an_assistant_saves_and_organizes_only_when_allowed_and_never_publishes(): void
    {
        $item = Item::factory()->fetched('Sourdough.')->create(['note' => 'Mine']);
        $item->attachTagNames(['old']);
        $shared = ReadingList::query()->create(['name' => 'Shared']);
        $shared->forceFill(['share_token' => 'abc'])->save();
        ReadingList::query()->create(['name' => 'Bake']);
        $call = fn (string $token, string $tool, array $arguments): TestResponse => $this->mcp($token, 'tools/call', ['name' => $tool, 'arguments' => $arguments]);
        $change = ['id' => (string) $item->id, 'add_tags' => ['new'], 'remove_tags' => ['old', 'never-made'], 'add_to_lists' => ['bake'], 'note' => 'Added', 'archived' => true];

        // A read-only connection never gains write permission from the global switch.
        $readerGrant = $this->exchange($this->code(['write' => '1', 'expiry_notice' => '1']))->assertJsonPath('scope', 'library:read')->json();
        $reader = $readerGrant['access_token'];
        $this->assertFalse((bool) $this->user->tokens()->sole()->getAttribute('assistant_expiry_notice'));
        $writer = $reader;
        $this->mcp($writer, 'tools/list')->assertJsonCount(4, 'result.tools');
        $call($writer, 'update_link', $change)->assertJsonPath('result.isError', true);
        $this->assertSame('Mine', $item->fresh()->note);

        $this->actingAs($this->user)->patch(route('settings.update'), ['assistants_write' => '1'])->assertSessionHasNoErrors();
        $this->mcp($reader, 'tools/list')->assertJsonCount(4, 'result.tools');
        $this->actingAs($this->user)->get(route('assistants.connect', $this->request()))->assertOk()->assertSee('name="duration"', false)->assertSee('name="write"', false);
        $this->actingAs($this->user)->get(route('assistants.connect', $this->request() + ['scope' => 'library:read']))->assertOk()->assertDontSee('name="write"', false);

        $call($reader, 'update_link', $change)->assertJsonPath('result.isError', true);
        $this->assertSame('Mine', $item->fresh()->note);
        $writerGrant = $this->exchange($this->code(['write' => '1', 'duration' => '7', 'expiry_notice' => '1']))->assertJsonPath('scope', 'library:read library:write')->json();
        $writer = $writerGrant['access_token'];
        $this->assertNotNull($this->user->tokens()->latest('id')->first()->expires_at);
        $this->assertTrue((bool) $this->user->tokens()->latest('id')->first()->getAttribute('assistant_expiry_notice'));

        $this->mcp($writer, 'tools/list')->assertJsonCount(7, 'result.tools');
        $this->withToken($writer)->postJson('/api/items', ['url' => 'https://example.com/a'])->assertForbidden();

        $call($writer, 'update_link', $change)->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.tags', ['new'])
            ->assertJsonPath('result.structuredContent.lists', ['Bake'])
            ->assertJsonPath('result.structuredContent.status', 'archived');
        $this->assertSame("Mine\n\nAdded", $item->fresh()->note);
        $this->assertSame('Sourdough.', $item->fresh()->content_text);
        $this->assertDatabaseMissing('tags', ['name' => 'never-made']);

        $call($writer, 'save_link', ['url' => 'https://example.com/a', 'lists' => ['Shared']])->assertJsonPath('result.isError', true);
        Tag::query()->create(['name' => 'fed', 'slug' => 'fed'])->forceFill(['feed_token' => 'def'])->save();
        $call($writer, 'update_link', ['id' => (string) $item->id, 'add_tags' => ['Fed']])->assertJsonPath('result.isError', true);
        $hidden = Item::factory()->create(['url' => 'https://example.com/gone', 'normalized_url' => app(UrlNormaliser::class)->normalise('https://example.com/gone')]);
        $hidden->readingLists()->attach($shared);
        $hidden->delete();
        $call($writer, 'save_link', ['url' => 'https://example.com/gone'])->assertJsonPath('result.isError', true);
        $this->assertTrue($hidden->fresh()->trashed());
        $hidden->forceDelete();
        $call($writer, 'save_link', ['url' => 'file:///etc/passwd'])->assertJsonPath('result.isError', true);
        $this->assertDatabaseCount('items', 1);
        $call($writer, 'save_link', ['url' => 'https://example.com/a', 'tags' => ['new']])->assertJsonPath('result.structuredContent.created', true);

        $call($writer, 'trash_link', ['id' => (string) $item->id])->assertJsonPath('result.structuredContent.trashed', true);
        $this->assertSoftDeleted($item);
        $public = Item::factory()->create();
        $public->readingLists()->attach($shared);
        $call($writer, 'trash_link', ['id' => (string) $public->id])->assertJsonPath('result.isError', true);
        $this->assertNotSoftDeleted($public);

        app(Settings::class)->set('assistants.write', false);
        $this->mcp($writer, 'tools/list')->assertJsonCount(4, 'result.tools');
        $call($writer, 'trash_link', ['id' => (string) $public->id])->assertJsonPath('result.isError', true);
        app(Settings::class)->set('assistants.write', true);

        $call($writer, 'update_link', ['id' => (string) $item->id, 'favorite' => true])->assertJsonPath('result.isError', true);

        app(Hooks::class)->addFilter('docket.assistants.write', fn (): bool => false);
        $this->mcp($writer, 'tools/list')->assertJsonCount(4, 'result.tools');
        $call($writer, 'update_link', ['id' => (string) $item->id, 'favorite' => true])->assertJsonPath('result.isError', true);

        $legacy = $this->user->createToken('Legacy', ['library:read']);
        $legacy->accessToken->forceFill(['client' => 'claude'])->save();
        $refresh = fn (string $credential): TestResponse => $this->post('/api/assistants/token', ['grant_type' => 'refresh_token', 'refresh_token' => $credential, 'client_id' => 'claude']);
        $this->travel(6)->days();
        $renewedWriter = $refresh($writerGrant['refresh_token'])->assertOk()->assertJsonPath('scope', 'library:read library:write')->json();
        $this->mcp($renewedWriter['access_token'], 'tools/list')->assertOk()->assertJsonCount(4, 'result.tools');
        $this->travel(2)->days();
        $this->mcp($renewedWriter['access_token'], 'tools/list')->assertUnauthorized();
        $refresh($renewedWriter['refresh_token'])->assertBadRequest();
        $this->mcp($legacy->plainTextToken, 'tools/list')->assertOk();
        $renewedReader = $refresh($readerGrant['refresh_token'])->assertOk()->assertJsonPath('scope', 'library:read')->json();
        $this->mcp($renewedReader['access_token'], 'tools/list')->assertOk();
        $this->travelBack();
        $writerId = $this->user->tokens()->where('abilities', '["library:read","library:write"]')->value('id');
        $this->actingAs($this->user)->delete(route('sessions.destroy'), ['extensions' => [$writerId]])->assertRedirect();
        Auth::forgetGuards();
        $refresh($renewedWriter['refresh_token'])->assertBadRequest();
    }

    /**
     * @since 0.24.0
     */
    public function test_only_known_assistants_get_a_token_that_only_reads(): void
    {
        foreach (['https://claude.ai.example.com/api/mcp/auth_callback', 'https://chatgpt.com/connector/oauth/a/../b', 'http://localhost.example.com:80/', 'http://localhost:99999/'] as $redirect) {
            $this->postJson('/api/assistants/register', ['redirect_uris' => [$redirect]])->assertBadRequest()->assertExactJson(['error' => 'invalid_redirect_uri']);
            $this->actingAs($this->user)->get(route('assistants.connect', $this->request($redirect)))->assertBadRequest();
        }
        $this->actingAs($this->user)->get(route('assistants.connect', $this->request(client: 'chatgpt')))->assertBadRequest();

        // What VS Code, Cursor and Gemini each register in one request.
        $gemini = [];
        foreach (['', '-sandbox', '-test'] as $host) {
            foreach (['r', 'a'] as $path) {
                $gemini[] = "https://oauth-redirect{$host}.googleusercontent.com/{$path}/user_bound_custom-mcp-52daa21ec0e9";
            }
        }
        foreach ([
            'desktop' => ['https://insiders.vscode.dev/redirect', 'https://vscode.dev/redirect', 'http://127.0.0.1/', 'http://127.0.0.1:33418/'],
            'gemini' => $gemini,
        ] as $client => $uris) {
            $this->postJson('/api/assistants/register', ['redirect_uris' => $uris])->assertCreated()->assertJsonPath('client_id', $client);
        }
        $this->postJson('/api/assistants/register', ['redirect_uris' => ['cursor://anysphere.cursor-mcp/oauth/callback', 'https://www.cursor.com/agents/mcp/oauth/callback']])->assertCreated();

        // No code goes to a forwarding page, or to another Google project.
        foreach (['https://vscode.dev/redirect' => 'desktop', 'https://oauth-redirect.googleusercontent.com/r/some-project' => 'gemini'] as $redirect => $client) {
            $this->actingAs($this->user)->get(route('assistants.connect', $this->request($redirect, $client)))->assertBadRequest();
        }

        $token = $this->exchange($this->code())->json('access_token');
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/items', ['url' => 'https://example.com/a'])->assertForbidden();
        $this->assertDatabaseCount('items', 0);

        foreach ([ExtensionPairing::ABILITIES, ['*']] as $abilities) {
            $this->mcp($this->user->createToken('Other', $abilities)->plainTextToken, 'tools/list')->assertForbidden();
        }

        // A code works only at the endpoint of the kind of client it was made for.
        $pairing = app(ExtensionPairing::class);
        $challenge = $this->request()['code_challenge'];
        $this->exchange($pairing->approve($this->user, 'chrome', 'Chrome', $challenge, self::REDIRECT))->assertBadRequest();
        Auth::forgetGuards();
        $this->postJson('/api/extensions/token', ['code' => $this->code(), 'code_verifier' => self::VERIFIER, 'redirect_uri' => self::REDIRECT])->assertBadRequest();
        $this->assertSame(3, $this->user->tokens()->count());
    }

    /**
     * @since 0.24.0
     */
    public function test_the_server_says_where_to_sign_in_and_refuses_other_sites(): void
    {
        $challenge = 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource/api/mcp').'"';
        $this->postJson('/api/mcp', [])->assertUnauthorized()->assertHeader('WWW-Authenticate', $challenge);
        $this->withToken('1|wrong')->postJson('/api/mcp', [])->assertUnauthorized()->assertHeader('WWW-Authenticate', $challenge);

        // A coding app is listed by the name it gives; a web assistant keeps its own.
        foreach (['desktop' => 'Claude Code', 'claude' => 'Claude'] as $client => $expected) {
            $connection = $this->user->createToken($client === 'desktop' ? 'A coding app' : 'Claude', ['library:read']);
            $connection->accessToken->forceFill(['client' => $client])->save();
            $this->mcp($connection->plainTextToken, 'initialize', ['clientInfo' => ['name' => 'claude-code', 'title' => "Claude\u{202E}  Code"]])->assertOk();
            $this->assertSame($expected, $connection->accessToken->fresh()->name);
        }

        $token = $this->user->createToken('Claude', ['library:read'])->plainTextToken;
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/mcp', [], ['Origin' => 'https://evil.example'])->assertForbidden();
        $this->mcp($token, 'ping')->assertOk();
    }

    /**
     * @since 0.24.0
     */
    public function test_signing_in_starts_without_a_library_and_only_where_offered(): void
    {
        config(['docket.hosted' => true, 'docket.hosted_features' => ['assistants']]);
        DB::enableQueryLog();

        $this->getJson('/.well-known/oauth-protected-resource')->assertOk();
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk();
        $this->postJson('/api/assistants/register', ['redirect_uris' => [self::REDIRECT]])->assertCreated();
        $this->postJson('/api/mcp', [])->assertUnauthorized()->assertHeader('WWW-Authenticate');
        $this->assertSame([], DB::getQueryLog());
        $this->get('/connect/prompt.md')->assertOk()->assertSee(url('/api/mcp'), false)->assertDontSee('ADDRESS')->assertDontSee('{app}', false)->assertDontSee('{server}', false)->assertDontSee('{https}', false);

        config(['docket.hosted_features' => []]);
        $this->get('/connect/prompt.md')->assertNotFound();
        $this->getJson('/.well-known/oauth-protected-resource')->assertNotFound();
        $this->getJson('/.well-known/oauth-authorization-server')->assertNotFound();
        $this->postJson('/api/assistants/register', ['redirect_uris' => [self::REDIRECT]])->assertNotFound();
    }

    /**
     * @since 0.24.0
     */
    public function test_the_consent_page_may_post_on_to_the_validated_origin_only(): void
    {
        $policy = fn (TestResponse $response): string => (string) $response->headers->get('Content-Security-Policy');
        $redirect = 'http://127.0.0.1:51234/callback';

        $this->assertStringContainsString("form-action 'self' http://127.0.0.1:51234;", $policy($this->actingAs($this->user)->get(route('assistants.connect', $this->request($redirect, 'desktop')))->assertOk()));
        foreach ([
            'cursor://anysphere.cursor-mcp/oauth/callback' => 'cursor:',
            'https://www.cursor.com/agents/mcp/oauth/callback' => 'https://www.cursor.com https://cursor.com',
        ] as $address => $sources) {
            $this->assertStringContainsString("form-action 'self' {$sources};", $policy($this->get(route('assistants.connect', $this->request($address, 'desktop')))->assertOk()));
        }
        $this->assertStringContainsString("form-action 'self';", $policy($this->get('/')));
    }
}
