<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Middleware\RequirePendingLogin;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\ConfirmedTwoFactorAuthenticationController;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController as FortifyRecoveryCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController;
use Laravel\Passkeys\Http\Controllers\PasskeyLoginController;
use Laravel\Passkeys\Http\Controllers\PasskeyRegistrationController;

// Single-user app: registration routes removed; the one account is seeded.
Route::middleware('guest')->group(
    function () {
        Route::get('login', [AuthenticatedSessionController::class, 'create'])
            ->name('login');

        Route::post('login', [AuthenticatedSessionController::class, 'store']);

        Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
            ->name('password.request');

        Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
            ->name('password.email');

        Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
            ->name('password.reset');

        Route::post('reset-password', [NewPasswordController::class, 'store'])
            ->name('password.store');
    }
);

Route::middleware(['guest', RequirePendingLogin::class])->group(function (): void {
    Route::get('two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'create'])->name('two-factor.login');
    Route::post('two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])->middleware('throttle:two-factor')->name('two-factor.login.store');
});

// A passkey is a sign-in method of its own, so it is open to a pending
// two-factor challenge too.
Route::middleware(['guest', 'throttle:passkeys'])->group(function (): void {
    Route::get('passkeys/login/options', [PasskeyLoginController::class, 'index'])->name('passkey.login-options');
    Route::post('passkeys/login', [PasskeyLoginController::class, 'store'])->name('passkey.login');
});

Route::middleware('auth')->group(
    function () {
        Route::middleware(['password.confirm', 'throttle:passkeys'])->group(function (): void {
            Route::get('user/passkeys/options', [PasskeyRegistrationController::class, 'index'])->name('passkey.registration-options');
            Route::post('user/passkeys', [PasskeyRegistrationController::class, 'store'])->name('passkey.store');
        });
        Route::delete('user/passkeys/{passkey}', [PasskeyRegistrationController::class, 'destroy'])->middleware('password.confirm')->name('passkey.destroy');
        // Where the Security page sends a browser whose confirmation has expired.
        Route::get('user/passkeys/confirm-identity', fn () => redirect()->route('settings.show', 'security'))->middleware('password.confirm')->name('passkey.confirm-identity');

        Route::get('verify-email', EmailVerificationPromptController::class)
            ->name('verification.notice');

        Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');

        Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
            ->middleware('throttle:6,1')
            ->name('verification.send');

        Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
            ->name('password.confirm');

        // Throttled: a stolen session must not be able to guess its way
        // past the confirmation.
        Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])
            ->middleware('throttle:6,1');

        Route::put('password', [PasswordController::class, 'update'])->name('password.update');

        Route::post('user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'store'])->middleware('password.confirm')->name('two-factor.enable');
        Route::post('user/confirmed-two-factor-authentication', [ConfirmedTwoFactorAuthenticationController::class, 'store'])->middleware(['password.confirm', 'throttle:6,1'])->name('two-factor.confirm');
        Route::delete('user/two-factor-authentication', [TwoFactorAuthenticationController::class, 'destroy'])->middleware('password.confirm')->name('two-factor.disable');
        Route::post('user/two-factor-recovery-codes', [FortifyRecoveryCodeController::class, 'store'])->middleware('password.confirm')->name('two-factor.regenerate-recovery-codes');

        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
            ->name('logout');
    }
);
