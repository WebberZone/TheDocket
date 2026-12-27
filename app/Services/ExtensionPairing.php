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

    public const LIBRARY_WRITE = 'library:write';

    public const CONNECTION_DURATIONS = [0, 7, 30, 90, 365];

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
     * Keep the same code issuer, including the hosted library prefix, and bind the
     * consent to the one-time code before it leaves this request.
     *
     * @since 0.28.0
     */
    public function approveAssistant(User $user, string $client, string $name, string $challenge, string $redirectUri, string $resource, bool $write, int $days, bool $expiryNotice = false): string
    {
        return DB::transaction(function () use ($user, $client, $name, $challenge, $redirectUri, $resource, $write, $days, $expiryNotice): string {
            $code = $this->approve($user, $client, $name, $challenge, $redirectUri);
            DB::table('extension_codes')->where('code_hash', hash('sha256', $code))->update([
                'assistant_write' => $write,
                'assistant_days' => $days,
                'assistant_expiry_notice' => $days > 0 && $expiryNotice,
                'resource' => $resource,
            ]);

            return $code;
        });
    }

    /**
     * A token for the code, or null. Any attempt uses the code up.
     *
     * @since 0.22.0
     *
     * @param  list<string>|null  $clients  the kinds of client this caller serves; extensions when null
     */
    public function exchange(string $code, string $verifier, string $redirectUri, ?array $clients = null, ?string $clientId = null, ?string $resource = null): ?NewAccessToken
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

        $assistant = array_key_exists($row->client, self::ASSISTANTS);
        if ($assistant && (($clientId !== null && $clientId !== $row->client) || ($resource !== null && $row->resource !== null && $resource !== $row->resource))) {
            return null;
        }

        $abilities = $assistant ? [self::LIBRARY_READ, ...($row->assistant_write ? [self::LIBRARY_WRITE] : [])] : self::ABILITIES;
        $expires = $assistant && $row->assistant_days > 0 ? now()->addDays((int) $row->assistant_days) : null;
        $token = $user->createToken($row->name, $abilities, $expires);
        $token->accessToken->forceFill([
            'client' => $row->client,
            'assistant_expiry_notice' => $assistant && $expires !== null && $row->assistant_expiry_notice,
        ])->save();

        return $token;
    }
}
