<?php

namespace Tests\Support;

/**
 * A software passkey: ES256 keys and "none" attestation, built as a browser
 * would send them.
 *
 * @since 0.22.0
 */
class FakeAuthenticator
{
    private \OpenSSLAsymmetricKey $key;

    public string $id;

    private string $userHandle = '';

    private int $counter = 0;

    public function __construct(public string $origin = 'http://localhost', public bool $verifiesUser = true)
    {
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'private_key_bits' => 2048, 'curve_name' => 'prime256v1']);
        $this->id = random_bytes(32);
    }

    /**
     * @param  array<string, mixed>  $options  from the registration options route
     * @return array<string, mixed>
     */
    public function create(array $options): array
    {
        $this->userHandle = self::decode($options['user']['id']);
        $ec = openssl_pkey_get_details($this->key)['ec'];
        $publicKey = self::cbor([1 => 2, 3 => -7, -1 => 1, -2 => str_pad($ec['x'], 32, "\0", STR_PAD_LEFT), -3 => str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)]);
        $data = $this->data($options['rp']['id'], 0x40).str_repeat("\0", 16).pack('n', strlen($this->id)).$this->id.$publicKey;

        return $this->credential([
            'clientDataJSON' => self::encode($this->clientData('webauthn.create', $options['challenge'])),
            'attestationObject' => self::encode("\xA3".self::cbor('fmt').self::cbor('none').self::cbor('attStmt')."\xA0".self::cbor('authData').self::bytes($data)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $options  from the sign-in options route
     * @return array<string, mixed>
     */
    public function get(array $options): array
    {
        $client = $this->clientData('webauthn.get', $options['challenge']);
        $data = $this->data($options['rpId']);
        openssl_sign($data.hash('sha256', $client, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return $this->credential([
            'clientDataJSON' => self::encode($client),
            'authenticatorData' => self::encode($data),
            'signature' => self::encode($signature),
            'userHandle' => self::encode($this->userHandle),
        ]);
    }

    public static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'));
    }

    /**
     * @param  array<string, string>  $response
     * @return array<string, mixed>
     */
    private function credential(array $response): array
    {
        return ['id' => self::encode($this->id), 'rawId' => self::encode($this->id), 'type' => 'public-key', 'response' => $response];
    }

    // RP ID hash, flags (present, verified, attested data) and counter.
    private function data(string $rpId, int $extra = 0): string
    {
        return hash('sha256', $rpId, true).chr(0x01 | ($this->verifiesUser ? 0x04 : 0) | $extra).pack('N', ++$this->counter);
    }

    private function clientData(string $type, string $challenge): string
    {
        return (string) json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $this->origin, 'crossOrigin' => false]);
    }

    private static function cbor(mixed $value): string
    {
        if (is_int($value)) {
            return $value >= 0 ? self::head(0, $value) : self::head(1, -1 - $value);
        }

        if (is_string($value)) {
            // Map keys and the format name are text; coordinates are bytes.
            return strlen($value) === 32 ? self::bytes($value) : self::head(3, strlen($value)).$value;
        }

        $out = self::head(5, count($value));

        foreach ($value as $key => $item) {
            $out .= self::cbor($key).self::cbor($item);
        }

        return $out;
    }

    private static function bytes(string $value): string
    {
        return self::head(2, strlen($value)).$value;
    }

    private static function head(int $major, int $length): string
    {
        return match (true) {
            $length < 24 => chr($major << 5 | $length),
            $length < 256 => chr($major << 5 | 24).chr($length),
            default => chr($major << 5 | 25).pack('n', $length),
        };
    }
}
