<?php

namespace App\Services\Ai\ChatGpt;

/**
 * Checks an ID token's signature against the issuer's published keys, then its
 * claims. Only RS256 is accepted, whatever the token says about itself.
 *
 * @since 0.23.0
 */
class IdToken
{
    private const DISCOVERY = '/.well-known/openid-configuration';

    public function __construct(private readonly Http $http, private readonly string $issuer) {}

    /**
     * @since 0.23.0
     *
     * @return string the account's identifier
     *
     * @throws ChatGptException
     */
    public function subject(#[\SensitiveParameter] string $token, string $clientId, string $nonce): string
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            throw ChatGptException::unverified();
        }

        $header = $this->json($this->decode($parts[0]));
        $claims = $this->json($this->decode($parts[1]));

        if (($header['alg'] ?? null) !== 'RS256' || ! is_string($header['kid'] ?? null)
            || openssl_verify($parts[0].'.'.$parts[1], $this->decode($parts[2]), $this->publicKey($header['kid']), OPENSSL_ALGO_SHA256) !== 1) {
            throw ChatGptException::unverified();
        }

        if (($claims['iss'] ?? null) !== $this->issuer
            || ! in_array($clientId, (array) ($claims['aud'] ?? []), true)
            || (int) ($claims['exp'] ?? 0) <= now()->getTimestamp()
            || ! is_string($claims['nonce'] ?? null) || ! hash_equals($nonce, $claims['nonce'])
            || ! is_string($claims['sub'] ?? null) || $claims['sub'] === '') {
            throw ChatGptException::unverified();
        }

        return $claims['sub'];
    }

    /**
     * Where the issuer says an endpoint is, if it is on the issuer's own host.
     *
     * @since 0.23.0
     */
    public function endpoint(string $name): ?string
    {
        $url = $this->fetch($this->issuer.self::DISCOVERY)[$name] ?? null;

        return is_string($url) && str_starts_with($url, $this->issuer.'/') ? $url : null;
    }

    private function publicKey(string $keyId): string
    {
        $keys = $this->endpoint('jwks_uri');

        foreach ((array) ($keys === null ? [] : ($this->fetch($keys)['keys'] ?? [])) as $key) {
            if (($key['kid'] ?? null) === $keyId && ($key['kty'] ?? null) === 'RSA' && is_string($key['n'] ?? null) && is_string($key['e'] ?? null)) {
                return $this->pem($this->decode($key['n']), $this->decode($key['e']));
            }
        }

        throw ChatGptException::unverified();
    }

    /**
     * An RSA public key in the form OpenSSL reads, from its two numbers.
     */
    private function pem(string $modulus, string $exponent): string
    {
        $integer = fn (string $bytes): string => $this->der("\x02", (ord($bytes[0] ?? "\0") > 127 ? "\0" : '').$bytes);
        $key = $this->der("\x30", $integer($modulus).$integer($exponent));
        // The fixed "this is an RSA key" header.
        $algorithm = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $public = $this->der("\x30", $algorithm.$this->der("\x03", "\0".$key));

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($public), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function der(string $tag, string $value): string
    {
        $length = strlen($value);

        if ($length < 128) {
            return $tag.chr($length).$value;
        }

        $bytes = ltrim(pack('N', $length), "\0");

        return $tag.chr(0x80 | strlen($bytes)).$bytes.$value;
    }

    private function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), false);
    }

    /**
     * @return array<mixed>
     */
    private function json(string $value): array
    {
        $data = json_decode($value, true);

        return is_array($data) ? $data : [];
    }

    /**
     * @return array<mixed>
     */
    private function fetch(string $url): array
    {
        $response = $this->http->send('GET', $url);

        return $response['status'] === 200 ? $this->json($response['body']) : throw ChatGptException::unavailable();
    }
}
