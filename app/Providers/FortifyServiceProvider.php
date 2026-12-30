<?php

namespace App\Providers;

use App\Models\SignIn;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Events\PasskeyVerified;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(6)
            ->by('two-factor:'.$request->session()->get('login.id')));

        // Five sign-ins a minute, as for passwords: each takes two requests.
        RateLimiter::for('passkeys', fn (Request $request) => Limit::perMinute(10)->by('passkeys:'.$request->ip()));

        Event::listen(Login::class, function (Login $event): void {
            if ($event->guard !== 'web') {
                return;
            }

            SignIn::record(match (true) {
                Auth::guard('web')->viaRemember() => 'remembered',
                request()->routeIs('passkey.login') => 'passkey',
                request()->routeIs('two-factor.login.store') => 'two-factor',
                default => 'password',
            });
        });
        Event::listen(TwoFactorAuthenticationFailed::class, fn () => SignIn::record('two-factor', false));

        // A half-finished password sign-in ends with a passkey one.
        Event::listen(PasskeyVerified::class, fn () => session()->forget('login'));

        Event::listen(TwoFactorAuthenticationConfirmed::class, function (TwoFactorAuthenticationConfirmed $event): void {
            $event->user->setRememberToken(Str::random(60));
            $event->user->save();
        });
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));
    }
}
