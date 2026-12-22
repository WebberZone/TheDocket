<?php

namespace App\Support;

/**
 * The domain and origin passkeys are bound to, taken from the configured
 * address and never from a request.
 *
 * @since 0.22.0
 */
final class PasskeySite
{
    /**
     * @since 0.22.0
     *
     * @return array<string, mixed> config values for the passkey library
     */
    public static function config(string $url): array
    {
        // Browsers report an origin in lower case and without the default port.
        $parts = parse_url(strtolower($url)) ?: [];
        $host = (string) ($parts['host'] ?? '');
        $scheme = $parts['scheme'] ?? 'https';
        $port = $parts['port'] ?? null;
        $origin = $scheme.'://'.$host.($port === null || $port === ($scheme === 'http' ? 80 : 443) ? '' : ':'.$port);

        return ['passkeys.relying_party_id' => $host, 'passkeys.allowed_origins' => [$origin]];
    }

    /**
     * Browsers only offer passkeys on HTTPS domain names, and on localhost.
     *
     * @since 0.22.0
     */
    public static function supports(string $url): bool
    {
        $url = strtolower($url);
        $host = (string) parse_url($url, PHP_URL_HOST);

        return $host === 'localhost'
            || (parse_url($url, PHP_URL_SCHEME) === 'https' && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false);
    }
}
