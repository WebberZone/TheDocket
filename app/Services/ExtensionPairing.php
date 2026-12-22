<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;

/**
 * Connects a browser extension with a single-use code bound to PKCE (S256).
 *
 * @since 0.22.0
 */
class ExtensionPairing
{
    public const CLIENTS = ['chrome' => 'Chrome', 'firefox' => 'Firefox', 'safari' => 'Safari'];

    /** All an extension may do. */
    public const ABILITIES = ['items:save'];

    private const MINUTES = 2;

    /**
     * @since 0.22.0
     *
     * @return string the code, stored only as a hash
     */
    public function approve(User $user, string $client, string $name, string $challenge, string $redirectUri): string
    {
        DB::table('extension_codes')->where('expires_at', '<', now())->delete();
        $code = Str::random(64);

        DB::table('extension_codes')->insert([
            'code_hash' => hash('sha256', $code),
            'user_id' => $user->id,
            'challenge' => $challenge,
            'redirect_uri' => $redirectUri,
            'client' => $client,
            'name' => $name,
            'expires_at' => now()->addMinutes(self::MINUTES),
        ]);

        return $code;
    }

    /**
     * A token for the code, or null. Any attempt uses the code up.
     *
     * @since 0.22.0
     */
    public function exchange(string $code, string $verifier, string $redirectUri): ?NewAccessToken
    {
        $row = DB::table('extension_codes')->where('code_hash', hash('sha256', $code))->first();

        // Only the request that deletes the row may use it.
        if ($row === null || DB::table('extension_codes')->where('id', $row->id)->delete() !== 1) {
            return null;
        }

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $user = User::query()->find($row->user_id);

        if ($user === null || now()->greaterThan($row->expires_at) || $row->redirect_uri !== $redirectUri || ! hash_equals($row->challenge, $challenge)) {
            return null;
        }

        $token = $user->createToken($row->name, self::ABILITIES);
        $token->accessToken->forceFill(['client' => $row->client])->save();

        return $token;
    }
}
