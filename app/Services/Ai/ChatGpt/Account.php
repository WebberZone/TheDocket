<?php

namespace App\Services\Ai\ChatGpt;

use Throwable;

/**
 * Sign in with ChatGPT for open-source apps: PKCE and dynamic registration,
 * with a loopback address the owner pastes back, then refresh with rotation.
 * Depends on nothing but the three interfaces.
 *
 * @since 0.23.0
 */
class Account
{
    private const ISSUER = 'https://auth.openai.com';

    private const AUTHORIZE_URL = self::ISSUER.'/api/accounts/authorize';

    private const TOKEN_URL = self::ISSUER.'/api/accounts/oauth/token';

    private const REVOKE_URL = self::ISSUER.'/api/accounts/oauth/revoke';

    private const RESOURCE = 'https://api.openai.com/v1';

    public const REDIRECT_URI = 'http://127.0.0.1:1455/auth/callback';

    private const REGISTRATION_CLIENT_ID = 'dynamic_agent_client';

    private const SCOPE = 'openid profile email offline_access resource.invoke chatgpt.tokens.use.direct';

    private const REQUIRED_SCOPE = 'chatgpt.tokens.use.direct';

    private const FLOW_SECONDS = 900;

    private const REFRESH_MARGIN = 300;

    private const GONE = ['invalid_grant', 'invalid_refresh_token', 'token_expired', 'invalid_client'];

    private readonly IdToken $idToken;

    public function __construct(private readonly Http $http, private readonly Store $store, private readonly Lock $lock)
    {
        $this->idToken = new IdToken($http, self::ISSUER);
    }

    /**
     * @since 0.23.0
     */
    public function connected(): bool
    {
        return isset($this->store->read('tokens')['access_token']);
    }

    /**
     * Whether a sign-in was lost and has to be done again.
     *
     * @since 0.23.0
     */
    public function lapsed(): bool
    {
        return ! $this->connected() && $this->store->read('lapsed') !== null;
    }

    /**
     * Whether a sign-in is waiting for its address.
     *
     * @since 0.23.0
     */
    public function pending(): bool
    {
        return $this->store->read('flow') !== null;
    }

    /**
     * Where the owner can see and remove this app's access.
     *
     * @since 0.23.0
     */
    public function manageUrl(): ?string
    {
        $client = $this->store->read('client')['client_id'] ?? null;

        return is_string($client) ? 'https://chatgpt.com/settings/security?view=linked-apps&client_id='.rawurlencode($client) : null;
    }

    /**
     * Begin a sign-in. Switching workspace registers afresh, and replaces the
     * current connection only if it succeeds.
     *
     * @since 0.23.0
     *
     * @return string the address to open at OpenAI
     */
    public function start(string $agentName, bool $switch = false): string
    {
        return $this->lock->run(function () use ($agentName, $switch): string {
            $client = $switch ? null : ($this->store->read('client')['client_id'] ?? null);
            $flow = [
                'state' => $this->random(24),
                'nonce' => $this->random(24),
                'verifier' => $this->random(48),
                'client_id' => $client,
                'switch' => $switch,
                'expires_at' => now()->getTimestamp() + self::FLOW_SECONDS,
            ];
            $this->store->write('flow', $flow);
            $query = [
                'response_type' => 'code',
                'client_id' => $client ?? self::REGISTRATION_CLIENT_ID,
                'ext_agent_host_id' => $this->hostId(),
                'redirect_uri' => self::REDIRECT_URI,
                'scope' => self::SCOPE,
                'resource' => self::RESOURCE,
                'state' => $flow['state'],
                'nonce' => $flow['nonce'],
                'code_challenge_method' => 'S256',
                'code_challenge' => $this->base64url(hash('sha256', $flow['verifier'], true)),
            ] + ($client === null ? ['agent_name_hint' => $agentName] : []);

            return self::AUTHORIZE_URL.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        });
    }

    /**
     * Finish a sign-in from the address the owner pasted, which is untrusted.
     *
     * @since 0.23.0
     *
     * @throws ChatGptException
     */
    public function finish(#[\SensitiveParameter] string $address): void
    {
        $address = trim($address);

        if (strlen($address) > 4096 || ! str_starts_with($address, self::REDIRECT_URI.'?')) {
            throw ChatGptException::address();
        }

        parse_str((string) parse_url($address, PHP_URL_QUERY), $query);
        $query = array_filter($query, is_string(...));

        $this->lock->run(function () use ($query): void {
            $flow = $this->store->read('flow');

            if ($flow === null || $flow['expires_at'] < now()->getTimestamp()) {
                $this->store->write('flow', null);

                throw new ChatGptException('That sign-in expired. Start again.');
            }

            if (! hash_equals((string) $flow['state'], (string) ($query['state'] ?? ''))) {
                throw ChatGptException::address();
            }

            // An authorization code works once, so the attempt ends here either way.
            $this->store->write('flow', null);

            if (isset($query['error'])) {
                throw ChatGptException::refused();
            }

            $clientId = $query['client_id'] ?? (string) $flow['client_id'];

            if (($query['code'] ?? '') === '' || $clientId === '' || $clientId === self::REGISTRATION_CLIENT_ID
                || ($flow['client_id'] !== null && $flow['client_id'] !== $clientId)) {
                throw ChatGptException::address();
            }

            $stored = $flow['switch'] ? null : $this->store->read('client');
            $known = $stored['subject'] ?? null;
            $succeeded = ($stored['succeeded'] ?? false) || $known !== null;

            if (! $flow['switch']) {
                $this->store->write('client', array_filter(['client_id' => $clientId, 'subject' => $known, 'succeeded' => $succeeded]));
            }

            try {
                $this->exchange($flow, $clientId, $query['code'], $known);
            } catch (Throwable $e) {
                // A registration that has never worked could leave the owner stuck with it.
                if (! $flow['switch'] && ! $succeeded) {
                    $this->store->write('client', null);
                }

                throw $e;
            }
        });
    }

    /**
     * Swap the code for tokens and keep them.
     *
     * @since 0.23.0
     *
     * @param  array<string, mixed>  $flow
     *
     * @throws ChatGptException
     */
    private function exchange(array $flow, string $clientId, string $code, ?string $known): void
    {
        $reply = $this->token([
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'code' => $code,
            'code_verifier' => $flow['verifier'],
            'redirect_uri' => self::REDIRECT_URI,
            'resource' => self::RESOURCE,
        ]);
        $body = $reply['body'];

        if ($reply['status'] !== 200 || ! is_string($body['access_token'] ?? null) || ! is_string($body['refresh_token'] ?? null)) {
            throw ChatGptException::unverified();
        }

        if (! in_array(self::REQUIRED_SCOPE, preg_split('/\s+/', (string) ($body['scope'] ?? '')) ?: [], true)) {
            throw ChatGptException::refused();
        }

        $subject = $this->idToken->subject((string) ($body['id_token'] ?? ''), $clientId, (string) $flow['nonce']);

        if ($known !== null && $known !== $subject) {
            throw new ChatGptException('That is a different ChatGPT account. Use Switch workspace, or disconnect first.');
        }

        $this->store->write('client', ['client_id' => $clientId, 'subject' => $subject, 'succeeded' => true]);
        $this->keep($body, $clientId);
    }

    /**
     * The token for an API call, refreshed when it is close to expiring.
     * Pass the token OpenAI just refused to force one refresh.
     *
     * @since 0.23.0
     *
     * @throws ChatGptException
     *
     * @phpstan-impure
     */
    public function accessToken(#[\SensitiveParameter] ?string $refused = null): string
    {
        $tokens = $this->store->read('tokens') ?? throw ChatGptException::expired();

        if ($refused === null && now()->getTimestamp() < $tokens['expires_at'] - self::REFRESH_MARGIN) {
            return $tokens['access_token'];
        }

        return $this->lock->run(function () use ($tokens, $refused): string {
            // Another process may have refreshed while this one waited, or already.
            $current = $this->store->read('tokens') ?? throw ChatGptException::expired();

            if ($current['access_token'] !== ($refused ?? $tokens['access_token'])) {
                return $current['access_token'];
            }

            return $this->refresh($current, $refused !== null);
        });
    }

    /**
     * Forget the tokens, then ask OpenAI to revoke them.
     *
     * @since 0.23.0
     */
    public function disconnect(): void
    {
        $tokens = $this->lock->run(function (): ?array {
            $tokens = $this->store->read('tokens');
            $stored = $this->store->read('client');

            foreach (['tokens', 'flow', 'lapsed'] as $name) {
                $this->store->write($name, null);
            }

            $this->store->write('client', isset($stored['client_id']) ? array_filter([
                'client_id' => $stored['client_id'],
                'succeeded' => ($stored['succeeded'] ?? false) || isset($stored['subject']),
            ]) : null);

            return $tokens;
        });

        if ($tokens === null) {
            return;
        }

        try {
            $url = $this->idToken->endpoint('revocation_endpoint') ?? self::REVOKE_URL;
        } catch (ChatGptException) {
            // Discovery is down: the known address still revokes.
            $url = self::REVOKE_URL;
        }

        try {
            $this->http->send('POST', $url, [], http_build_query([
                'token' => $tokens['refresh_token'],
                'token_type_hint' => 'refresh_token',
                'client_id' => $tokens['client_id'],
            ]), 'application/x-www-form-urlencoded');
        } catch (ChatGptException) {
            // Nothing is stored here any more; the owner can also remove access in ChatGPT.
        }
    }

    /**
     * @param  array<string, mixed>  $tokens
     */
    private function refresh(#[\SensitiveParameter] array $tokens, bool $forced): string
    {
        try {
            $reply = $this->token([
                'grant_type' => 'refresh_token',
                'client_id' => $tokens['client_id'],
                'refresh_token' => $tokens['refresh_token'],
                'resource' => self::RESOURCE,
            ]);
        } catch (ChatGptException $e) {
            $reply = ['status' => 0, 'body' => []];
        }

        $error = $reply['body']['error'] ?? null;
        $error = is_array($error) ? ($error['code'] ?? null) : $error;

        // Only an answer that says the sign-in is over removes it, never an outage.
        if (in_array($reply['status'], [400, 401], true) && is_string($error) && (in_array($error, self::GONE, true) || str_starts_with($error, 'refresh_token_'))) {
            $this->store->write('tokens', null);
            $this->store->write('lapsed', ['at' => now()->getTimestamp()]);

            if ($error === 'invalid_client') {
                $this->store->write('client', null);
            }

            throw ChatGptException::expired();
        }

        if ($reply['status'] !== 200 || ! is_string($reply['body']['access_token'] ?? null)) {
            return ! $forced && $tokens['expires_at'] > now()->getTimestamp() ? $tokens['access_token'] : throw ChatGptException::unavailable();
        }

        $this->keep($reply['body'] + ['refresh_token' => $tokens['refresh_token']], (string) $tokens['client_id']);

        return $reply['body']['access_token'];
    }

    /**
     * @param  array<mixed>  $body
     */
    private function keep(#[\SensitiveParameter] array $body, string $clientId): void
    {
        $this->store->write('tokens', [
            'access_token' => $body['access_token'],
            'refresh_token' => $body['refresh_token'],
            'client_id' => $clientId,
            'expires_at' => now()->getTimestamp() + max(60, (int) ($body['expires_in'] ?? 3600)),
        ]);
        $this->store->write('lapsed', null);
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array{status: int, body: array<mixed>}
     */
    private function token(#[\SensitiveParameter] array $form): array
    {
        $response = $this->http->send('POST', self::TOKEN_URL, [], http_build_query($form), 'application/x-www-form-urlencoded');
        $body = json_decode($response['body'], true);

        return ['status' => $response['status'], 'body' => is_array($body) ? $body : []];
    }

    private function hostId(): string
    {
        $id = $this->store->read('host')['id'] ?? null;

        if (! is_string($id)) {
            $hex = bin2hex(random_bytes(16));
            $hex[12] = '4';
            $hex[16] = '89ab'[random_int(0, 3)];
            $id = 'urn:uuid:'.implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)]);
            $this->store->write('host', ['id' => $id]);
        }

        return $id;
    }

    /**
     * @param  positive-int  $bytes
     */
    private function random(int $bytes): string
    {
        return $this->base64url(random_bytes($bytes));
    }

    private function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
