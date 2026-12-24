<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\Libraries;
use App\Support\Branding;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable {
        PasskeyAuthenticatable::getPasskeyUserHandle as private defaultPasskeyUserHandle;
    }

    /**
     * Each library's account is user 1, so the library is part of the handle.
     * Without it, a passkey added in one library would replace another's on
     * the same device.
     *
     * @since 0.22.0
     */
    public function getPasskeyUserHandle(): string
    {
        $library = app(Libraries::class)->current();

        return $library === null
            ? $this->defaultPasskeyUserHandle()
            : hash_hmac('sha256', $library->key.'|'.$this->defaultPasskeyUserHandle(), (string) config('passkeys.user_handle_secret'));
    }

    /**
     * The address in the two-factor QR code, naming this install's brand.
     *
     * @since 0.23.0
     */
    public function twoFactorQrCodeUrl(): string
    {
        return app(TwoFactorAuthenticationProvider::class)->qrCodeUrl(
            Branding::name(),
            $this->email,
            Fortify::currentEncrypter()->decrypt($this->two_factor_secret),
        );
    }

    public function challengeSignature(): string
    {
        return hash_hmac('sha256', $this->password.'|'.$this->two_factor_secret, config('app.key'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
