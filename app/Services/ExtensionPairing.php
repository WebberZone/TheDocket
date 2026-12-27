<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;

/**
 * Connects a browser extension or an AI assistant with a single-use code bound
 * to PKCE (S256).
 *
 * @since 0.22.0
 */
class ExtensionPairing
{
    public const CLIENTS = ['chrome' => 'Chrome', 'edge' => 'Edge', 'firefox' => 'Firefox', 'safari' => 'Safari'];

    /** All an extension may do. */
    public const ABILITIES = ['items:save'];

    /** @since 0.24.0 */
    public const ASSISTANTS = ['claude' => 'Claude', 'chatgpt' => 'ChatGPT', 'gemini' => 'Gemini', 'desktop' => 'A coding app'];

    /**
     * All an assistant may do.
     *
     * @since 0.24.0
     */
    public const LIBRARY_READ = 'library:read';

    /**
     * Also given to an assistant the owner lets save and organize.
     *
     * @since 0.25.0
     */
    public const LIBRARY_WRITE = 'library:write';

    private const MINUTES = 2;

    /**
     * @since 0.22.0
     *
     * @return string the code, stored only as a hash
     */
    public function approve(User $user, string $client, string $name, string $challenge, string $redirectUri, bool $write = false): string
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
            'write' => $write,
            'expires_at' => now()->addMinutes(self::MINUTES),
        ]);

        return $code;
    }

    /**
     * A token for the code, or null. Any attempt uses the code up.
     *
     * @since 0.22.0
     *
     * @param  list<string>|null  $clients  the kinds of client this caller serves; extensions when null
     */
    public function exchange(string $code, string $verifier, string $redirectUri, ?array $clients = null): ?NewAccessToken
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

        if (! in_array($row->client, $clients ?? array_keys(self::CLIENTS), true)) {
            return null;
        }

        $assistant = $row->write ? [self::LIBRARY_READ, self::LIBRARY_WRITE] : [self::LIBRARY_READ];
        $token = $user->createToken($row->name, array_key_exists($row->client, self::ASSISTANTS) ? $assistant : self::ABILITIES);
        $token->accessToken->forceFill(['client' => $row->client])->save();

        return $token;
    }
}
