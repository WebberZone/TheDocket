<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\TwoFactorAuthenticationProvider;
use Tests\TestCase;

/**
 * Connecting browser extensions, and ending sessions.
 *
 * @since 0.22.0
 */
class ExtensionConnectionTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFIER = 'verifier-verifier-verifier-verifier-verifier';

    private const STATE = 'state-state-state-state';

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /**
     * @return array<string, string>
     */
    private function request(string $verifier = self::VERIFIER): array
    {
        return [
            'client' => 'chrome',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'redirect_uri' => route('extensions.connected'),
            'state' => self::STATE,
        ];
    }

    private function confirmed(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function code(User $user, string $verifier = self::VERIFIER, string $name = ''): string
    {
        $location = (string) $this->confirmed($user)->post('/extensions/connect', $this->request($verifier) + ['allow' => '1', 'name' => $name])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(route('extensions.connected').'#', $location);
        parse_str((string) parse_url($location, PHP_URL_FRAGMENT), $answer);
        $this->assertSame(self::STATE, $answer['state']);

        return $answer['code'];
    }

    private function exchange(string $code, string $verifier = self::VERIFIER, ?string $redirect = null): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/api/extensions/token', ['code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => $redirect ?? route('extensions.connected')]);
    }

    private function bearer(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @since 0.22.0
     */
    public function test_approval_names_the_extension_and_gives_a_token_that_only_saves(): void
    {
        $user = User::factory()->create();
        $this->confirmed($user)->get(route('extensions.connect', $this->request()))->assertOk()->assertSee('Save to ISentThis for Chrome')->assertSee('Save the pages you choose');
        // Enter in the name field presses the form's first submit button.
        $page = new \DOMDocument();
        @$page->loadHTML((string) $this->get(route('extensions.connect', $this->request()))->getContent());
        $this->assertSame('1', (string) (new \DOMXPath($page))->evaluate('string((//form[.//input[@name="name"]]//button[@type="submit" and not(@form)])[1]/@value)'));

        $code = $this->code($user, self::VERIFIER, 'Work laptop');
        $this->assertDatabaseMissing('extension_codes', ['code_hash' => $code]);
        $token = $this->exchange($code)->assertCreated()->json('token');

        $stored = $user->tokens()->sole();
        $this->assertSame(['Work laptop', ['items:save'], 'chrome'], [$stored->name, $stored->abilities, $stored->getAttribute('client')]);
        $this->bearer($token)->postJson('/api/items', ['url' => 'https://example.com/a'])->assertCreated();
        $this->bearer($token)->getJson('/api/highlights/notes')->assertForbidden();

        // The extension's own Disconnect.
        $this->bearer($token)->deleteJson('/api/extensions/token')->assertNoContent();
        $this->bearer($token)->postJson('/api/items', ['url' => 'https://example.com/b'])->assertUnauthorized();
    }

    /**
     * @since 0.22.0
     */
    public function test_a_reused_expired_swapped_or_wrong_code_gives_no_token(): void
    {
        $user = User::factory()->create();

        $code = $this->code($user);
        $this->exchange($code)->assertCreated();
        $this->exchange($code)->assertStatus(400);

        $code = $this->code($user);
        $this->travel(3)->minutes();
        $this->exchange($code)->assertStatus(400);

        // Another installation's code with this one's verifier.
        $other = str_repeat('b', 43);
        $swapped = $this->code($user, $other);
        $this->exchange($swapped)->assertStatus(400);
        // The failed attempt used it up.
        $this->exchange($swapped, $other)->assertStatus(400);

        $this->travel(2)->minutes();
        $this->exchange($this->code($user), str_repeat('x', 43))->assertStatus(400);
        $this->exchange($this->code($user), self::VERIFIER, 'https://evil.example/extensions/connected')->assertStatus(400);

        $this->assertSame(1, $user->tokens()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_a_changed_request_is_refused_and_cancel_grants_nothing(): void
    {
        $user = User::factory()->create();

        foreach ([['redirect_uri' => 'https://evil.example/extensions/connected'], ['redirect_uri' => route('extensions.connected').'/x'], ['code_challenge_method' => 'plain'], ['client' => 'other']] as $change) {
            $this->confirmed($user)->get(route('extensions.connect', array_merge($this->request(), $change)))->assertStatus(400);
            $this->post('/extensions/connect', array_merge($this->request(), $change, ['allow' => '1']))->assertStatus(400);
        }

        $location = (string) $this->post('/extensions/connect', $this->request() + ['allow' => '0'])->headers->get('Location');
        $this->assertSame(route('extensions.connected').'#error=access_denied&state='.self::STATE, $location);
        $this->assertDatabaseCount('extension_codes', 0);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_pending_two_factor_sign_in_cannot_approve_and_returns_to_the_request(): void
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-one'])),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $url = route('extensions.connect', $this->request());

        $this->get($url)->assertRedirect(route('login'));
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->post('/extensions/connect', $this->request() + ['allow' => '1'])->assertRedirect(route('login'));
        $this->assertDatabaseCount('extension_codes', 0);
        $this->get($url)->assertRedirect(route('login'));

        $response = $this->post('/two-factor-challenge', ['recovery_code' => 'recovery-code-one']);
        $this->assertSame($url, $response->headers->get('Location'));
    }

    /**
     * Another browser's session row.
     */
    private function webSession(User $user, string $id, string $agent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36'): string
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '192.0.2.1', 'user_agent' => $agent, 'payload' => '', 'last_activity' => time()]);

        return hash('sha256', $id);
    }

    /**
     * @since 0.22.0
     */
    public function test_sessions_and_extensions_are_ended_one_or_many_at_a_time(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['remember_token' => 'old']);
        $stranger = User::factory()->create();
        $first = $this->webSession($user, str_repeat('a', 40));
        $this->webSession($user, str_repeat('b', 40));
        $theirs = $this->webSession($stranger, str_repeat('c', 40));
        $one = $this->exchange($this->code($user, self::VERIFIER, 'One'))->json('token');
        $two = $this->exchange($this->code($user, self::VERIFIER, 'Two'))->json('token');
        $manual = $user->createToken('Script', ['items:save'])->plainTextToken;
        $id = (int) explode('|', $one)[0];

        $this->actingAs($user)->get(route('settings.show', 'security'))->assertSee('Chrome on macOS')->assertSee('One')->assertSee('Two')->assertDontSee(str_repeat('a', 40));

        $this->delete(route('sessions.destroy'), ['sessions' => [$first, $theirs], 'extensions' => [$id]])
            ->assertSessionHas('status', 'Ended 2. 1 could not be ended: already gone, or not yours.');

        $this->assertDatabaseMissing('sessions', ['id' => str_repeat('a', 40)]);
        $this->assertDatabaseHas('sessions', ['id' => str_repeat('b', 40)]);
        $this->assertDatabaseHas('sessions', ['id' => str_repeat('c', 40)]);
        $this->assertNotSame('old', $user->refresh()->remember_token);
        $this->bearer($one)->postJson('/api/items', ['url' => 'https://example.com/a'])->assertUnauthorized();
        $this->bearer($two)->postJson('/api/items', ['url' => 'https://example.com/a'])->assertCreated();

        Auth::forgetGuards();
        $this->withoutToken()->actingAs($user)->delete(route('sessions.destroy-all'))->assertRedirect(route('login'));

        $this->assertGuest('web');
        $this->assertDatabaseMissing('sessions', ['id' => str_repeat('b', 40)]);
        $this->assertDatabaseHas('sessions', ['id' => str_repeat('c', 40)]);
        $this->bearer($two)->postJson('/api/items', ['url' => 'https://example.com/c'])->assertUnauthorized();
        $this->bearer($manual)->postJson('/api/items', ['url' => 'https://example.com/c'])->assertCreated();
    }
}
