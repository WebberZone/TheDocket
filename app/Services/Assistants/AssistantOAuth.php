<?php

namespace App\Services\Assistants;

/**
 * The addresses of assistant sign-in, and which clients may use it. Clients
 * are told apart by their redirect address alone, so nothing is stored.
 *
 * @since 0.24.0
 */
class AssistantOAuth
{
    private const CALLBACKS = [
        'https://claude.ai/api/mcp/auth_callback' => 'claude',
        'https://claude.com/api/mcp/auth_callback' => 'claude',
        'https://chatgpt.com/connector_platform_oauth_redirect' => 'chatgpt',
    ];

    /**
     * The client key of a redirect address, or null when it may not be used.
     *
     * @since 0.24.0
     */
    public static function clientFor(string $redirectUri): ?string
    {
        if (strlen($redirectUri) > 2048) {
            return null;
        }

        if (isset(self::CALLBACKS[$redirectUri])) {
            return self::CALLBACKS[$redirectUri];
        }

        if (preg_match('#^https://chatgpt\.com/connector/oauth/[A-Za-z0-9_-]+\z#', $redirectUri) === 1) {
            return 'chatgpt';
        }

        if (preg_match('#^http://(?:localhost|127\.0\.0\.1):(\d{1,5})/[A-Za-z0-9/_-]*\z#', $redirectUri, $found) === 1) {
            return (int) $found[1] >= 1 && (int) $found[1] <= 65535 ? 'desktop' : null;
        }

        return null;
    }

    /**
     * The origin of an accepted redirect address.
     *
     * @since 0.24.0
     */
    public static function origin(string $redirectUri): string
    {
        $port = parse_url($redirectUri, PHP_URL_PORT);

        return parse_url($redirectUri, PHP_URL_SCHEME).'://'.parse_url($redirectUri, PHP_URL_HOST).($port ? ':'.$port : '');
    }

    /**
     * @since 0.24.0
     */
    public static function issuer(): string
    {
        return url('/');
    }

    /**
     * The address of the MCP server.
     *
     * @since 0.24.0
     */
    public static function resource(): string
    {
        return url('/api/mcp');
    }

    /**
     * @since 0.24.0
     */
    public static function resourceMetadataUrl(): string
    {
        return url('/.well-known/oauth-protected-resource/api/mcp');
    }
}
