<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\PasskeySite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\TwoFactorAuthenticationProvider;
use Laravel\Passkeys\Passkey;
use Tests\Support\FakeAuthenticator;
use Tests\TestCase;

/**
 * Passkey registration, sign-in and removal.
 *
 * @since 0.22.0
 */
class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 0.22.0
     */
    protected function setUp(): void
    {
        parent::setUp();
        config(PasskeySite::config('http://localhost'));
    }

    private function confirmed(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function register(User $user, FakeAuthenticator $device, string $name = 'Laptop'): void
    {
        $options = $this->confirmed($user)->getJson(route('passkey.registration-options'))->assertOk()->json('options');
        $this->postJson(route('passkey.store'), ['name' => $name, 'credential' => $device->create($options)])->assertOk();
        $this->app['auth']->guard('web')->logout();
        $this->flushSession();
    }

    /**
     * @return array<string, mixed>
     */
    private function assertion(FakeAuthenticator $device): array
    {
        return $device->get($this->getJson(route('passkey.login-options'))->assertOk()->json('options'));
    }

    /**
     * @since 0.22.0
     */
    public function test_a_passkey_signs_in_without_the_authenticator_challenge_and_resumes(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()), 'two_factor_confirmed_at' => now()])->save();
        $device = new FakeAuthenticator();
        $this->register($user, $device);

        $this->get(route('settings.show', 'security'))->assertRedirect(route('login'));
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
        $this->get(route('two-factor.login'))->assertSee('Sign in with a passkey');

        $this->postJson(route('passkey.login'), ['credential' => $this->assertion($device)])
            ->assertOk()->assertJson(['redirect' => route('settings.show', 'security')]);

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('login.id'));
        $this->assertNotNull(Passkey::query()->sole()->last_used_at);
    }

    /**
     * @since 0.22.0
     */
    public function test_a_wrong_origin_unverified_user_replay_or_removed_passkey_does_not_sign_in(): void
    {
        $user = User::factory()->create();
        $device = new FakeAuthenticator();
        $this->register($user, $device);

        $device->origin = 'http://evil.test';
        $this->postJson(route('passkey.login'), ['credential' => $this->assertion($device)])->assertStatus(422);
        $device->origin = 'http://localhost';
        $device->verifiesUser = false;
        $this->postJson(route('passkey.login'), ['credential' => $this->assertion($device)])->assertStatus(422);
        $device->verifiesUser = true;

        $answer = $this->assertion($device);
        $this->getJson(route('passkey.login-options'));
        $this->postJson(route('passkey.login'), ['credential' => $answer])->assertStatus(422);
        $this->assertGuest();

        $this->travel(2)->minutes();
        Passkey::query()->delete();
        $this->postJson(route('passkey.login'), ['credential' => $this->assertion($device)])->assertStatus(422);
        $this->assertGuest();
        // The password still works.
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
    }

    /**
     * @since 0.22.0
     */
    public function test_adding_and_removing_need_a_confirmed_password(): void
    {
        $user = User::factory()->create();
        $first = new FakeAuthenticator();
        $this->register($user, $first, 'Phone');
        $this->register($user, new FakeAuthenticator(), 'Key');
        $passkey = Passkey::query()->firstOrFail();

        $options = $this->confirmed($user)->getJson(route('passkey.registration-options'))->json('options');
        $this->postJson(route('passkey.store'), ['name' => 'Elsewhere', 'credential' => (new FakeAuthenticator('http://evil.test'))->create($options)])->assertStatus(422);
        $this->travel(2)->minutes();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => 0])->getJson(route('passkey.registration-options'))->assertStatus(423);
        $this->postJson(route('passkey.store'), ['name' => 'x', 'credential' => []])->assertStatus(423);
        $this->delete(route('passkey.destroy', $passkey))->assertRedirect(route('password.confirm'));
        $this->get(route('passkey.confirm-identity'))->assertRedirect(route('password.confirm'));
        $this->assertSame(2, Passkey::query()->count());

        $this->confirmed($user)->get(route('settings.show', 'security'))->assertSee('Phone')->assertSee('Key');
        $this->delete(route('passkey.destroy', $passkey))->assertRedirect();
        $this->assertSame(1, Passkey::query()->count());
    }

    /**
     * @since 0.22.0
     */
    public function test_the_domain_comes_from_configuration_not_the_request(): void
    {
        $this->get('/login', ['Host' => 'evil.test', 'X-Forwarded-Host' => 'evil.test']);
        $this->getJson('/passkeys/login/options', ['Host' => 'evil.test'])->assertJsonPath('options.rpId', 'localhost');
        $this->assertSame(['passkeys.relying_party_id' => 'read.example.com', 'passkeys.allowed_origins' => ['https://read.example.com:8443']], PasskeySite::config('https://read.example.com:8443/docket/'));
        // As the browser reports an origin: lower case, without the default port.
        $expected = ['passkeys.relying_party_id' => 'read.example.com', 'passkeys.allowed_origins' => ['https://read.example.com']];
        $this->assertSame($expected, PasskeySite::config('HTTPS://Read.Example.com:443/x'));
        $this->assertSame(['http://localhost'], PasskeySite::config('http://LocalHost:80')['passkeys.allowed_origins']);
        $this->assertTrue(PasskeySite::supports('HTTPS://Read.Example.com'));
        $this->assertTrue(PasskeySite::supports('https://read.example.com'));
        $this->assertFalse(PasskeySite::supports('http://read.example.com'));
        $this->assertFalse(PasskeySite::supports('https://192.0.2.1'));
    }

    /**
     * @since 0.22.0
     */
    public function test_passkey_requests_are_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->getJson(route('passkey.login-options'))->assertOk();
        }

        $this->getJson(route('passkey.login-options'))->assertStatus(429);
    }
}
