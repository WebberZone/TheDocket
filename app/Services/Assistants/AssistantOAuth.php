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
        'https://www.cursor.com/agents/mcp/oauth/callback' => 'desktop',
        'cursor://anysphere.cursor-mcp/oauth/callback' => 'desktop',
    ];

    /**
     * VS Code registers these beside its loopback address. They forward a code
     * wherever the request says, so no code is ever sent to them.
     */
    private const REGISTER_ONLY = ['https://vscode.dev/redirect', 'https://insiders.vscode.dev/redirect'];

    /**
     * Gemini's address holds an id made for one person's custom connector.
     * Other ids on these hosts belong to anyone's Google project.
     */
    private const GEMINI = '#^https://oauth-redirect(?:-sandbox|-test)?\.googleusercontent\.com/[ra]/user_bound_custom-mcp-[A-Za-z0-9_-]+\z#';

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

        if (preg_match(self::GEMINI, $redirectUri) === 1) {
            return 'gemini';
        }

        // Any port, or none, is the same app on the owner's computer (RFC 8252).
        if (preg_match('#^http://(?:localhost|127\.0\.0\.1)(?::(\d{1,5}))?/[A-Za-z0-9/_-]*\z#', $redirectUri, $found) === 1) {
            $port = (int) ($found[1] ?? 80);

            return $port >= 1 && $port <= 65535 ? 'desktop' : null;
        }

        return null;
    }

    /**
     * The client key of an address offered at registration. It may name more
     * than a code can be sent to.
     *
     * @since 0.24.0
     */
    public static function registrable(string $redirectUri): ?string
    {
        return in_array($redirectUri, self::REGISTER_ONLY, true) ? 'desktop' : self::clientFor($redirectUri);
    }

    /**
     * Where the consent form may end up, as Content-Security-Policy sources.
     * Browsers hold every redirect after the form to them.
     *
     * @since 0.24.0
     */
    public static function formActions(string $redirectUri): string
    {
        $scheme = (string) parse_url($redirectUri, PHP_URL_SCHEME);

        if ($scheme === 'cursor') {
            return 'cursor:';
        }

        $port = parse_url($redirectUri, PHP_URL_PORT);
        $origin = $scheme.'://'.parse_url($redirectUri, PHP_URL_HOST).($port ? ':'.$port : '');

        return match (true) {
            $origin === 'https://www.cursor.com' => $origin.' https://cursor.com',
            self::clientFor($redirectUri) === 'gemini' => $origin.' https://gemini.google.com',
            default => $origin,
        };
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
