<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_login_still_requires_and_accepts_an_existing_80_bit_secret(): void
    {
        $user = $this->twoFactorUser();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
        $this->get('/')->assertRedirect(route('login'));

        $this->post(route('two-factor.login.store'), [
            'code' => (new Google2FA())->getCurrentOtp($this->secret),
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->two_factor_secret, $user->fresh()->two_factor_secret);
    }

    public function test_invalid_authenticator_code_does_not_authenticate(): void
    {
        $user = $this->twoFactorUser();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->post(route('two-factor.login.store'), ['code' => 'invalid'])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
    }

    public function test_recovery_codes_are_one_time_and_can_complete_login(): void
    {
        $user = $this->twoFactorUser();
        app(GenerateNewRecoveryCodes::class)($user);
        $code = $user->fresh()->recoveryCodes()[0];

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => $code])
            ->assertRedirect(route('items.index', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($code, $user->fresh()->recoveryCodes());
    }

    public function test_setup_requires_confirmation_with_a_valid_authenticator_code(): void
    {
        $user = User::factory()->create();

        $this->be($user);
        $this->from(route('settings.show', 'security'))->post(route('two-factor.enable'))->assertRedirect(route('password.confirm'));
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->post(route('password.confirm'), ['password' => 'password'])->assertRedirect(route('settings.show', 'security'));
        $this->assertNull($user->fresh()->two_factor_secret);
        $this->post(route('two-factor.enable'))->assertRedirect();
        $this->get(route('settings.show', 'security'))->assertSee('Setup key:');
        $remember = $user->getRememberToken();
        $pending = $user->fresh();
        $this->assertNotNull($pending->two_factor_secret);
        $this->assertNull($pending->two_factor_confirmed_at);

        $secret = app('encrypter')->decrypt($pending->two_factor_secret);
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/D', $secret);
        $this->post(route('two-factor.confirm'), [
            'code' => (new Google2FA())->getCurrentOtp($secret),
        ])->assertRedirect();

        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());
        $this->assertNotSame($remember, $user->fresh()->getRememberToken());
    }

    public function test_owner_can_reset_two_factor_from_the_console(): void
    {
        $user = $this->twoFactorUser();
        app(GenerateNewRecoveryCodes::class)($user);

        $this->artisan('docket:reset-two-factor')
            ->expectsConfirmation('Disable two-factor authentication for the owner account?', 'yes')
            ->assertSuccessful();

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_recovery_codes);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_pending_sign_in_expires_and_is_invalidated_by_a_password_change(): void
    {
        $user = $this->twoFactorUser();
        $credentials = ['email' => $user->email, 'password' => 'password', 'remember' => true];
        $this->post('/login', $credentials)->assertSessionHas('login.remember', true);
        $this->travel(6)->minutes();
        $this->get(route('two-factor.login'))->assertSessionHas('status', 'Your sign-in expired. Enter your password again.')
            ->assertRedirect(route('login'))->assertSessionMissing('login.id');

        $this->post('/login', $credentials);
        $user->update(['password' => 'new-password']);
        $this->post(route('two-factor.login.store'), ['code' => (new Google2FA())->getCurrentOtp($this->secret)])
            ->assertRedirect(route('login'))->assertSessionMissing('login.id');
        $this->assertGuest();
    }

    public function test_repeated_incorrect_codes_are_throttled(): void
    {
        $user = $this->twoFactorUser();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('two-factor.login.store'), ['code' => 'invalid'])->assertSessionHasErrors('code');
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->post(route('two-factor.login.store'), ['code' => 'invalid'])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_sensitive_changes_require_recent_password_confirmation(): void
    {
        $user = $this->twoFactorUser();
        app(GenerateNewRecoveryCodes::class)($user);
        $original = $user->fresh()->recoveryCodes();
        $this->be($user);
        $this->post(route('two-factor.regenerate-recovery-codes'))->assertRedirect(route('password.confirm'));
        $this->delete(route('two-factor.disable'))->assertRedirect(route('password.confirm'));
        $this->assertSame($original, $user->fresh()->recoveryCodes());

        $this->post(route('two-factor.regenerate-recovery-codes'))->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm'), ['password' => 'password'])->assertRedirect();
        $this->assertSame($original, $user->fresh()->recoveryCodes());
        $this->post(route('two-factor.regenerate-recovery-codes'))->assertRedirect();
        $this->assertEmpty(array_intersect($original, $user->fresh()->recoveryCodes()));
        $this->delete(route('two-factor.disable'))->assertRedirect();
        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    private string $secret;

    private function twoFactorUser(): User
    {
        $this->secret = (new Google2FA())->generateSecretKey(16);
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => app('encrypter')->encrypt($this->secret),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }
}
