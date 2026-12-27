<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Assistants\McpServer;
use App\Services\Assistants\OrganizingTools;
use App\Services\ExtensionPairing;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * The MCP server an assistant reads the library through.
 *
 * @since 0.24.0
 */
class McpController extends Controller
{
    /**
     * @since 0.24.0
     */
    public function __invoke(Request $request, McpServer $server): Response
    {
        // The ability must be named: '*', which older tokens hold, is not enough.
        $token = $request->user()?->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken && in_array(ExtensionPairing::LIBRARY_READ, $token->abilities ?? [], true), 403, 'This token may not read the library.');

        $reply = $server->handle($request->getContent(), $request->headers->get('MCP-Protocol-Version'), in_array(ExtensionPairing::LIBRARY_WRITE, $token->abilities ?? [], true) && app(OrganizingTools::class)->offered($request->user()));

        if ($request->json('method') === 'initialize') {
            $this->nameAfterApp($token, $request->json('params.clientInfo'));
        }

        if ($reply['body'] === null) {
            return response('', $reply['status']);
        }

        return response()->json($reply['body'], $reply['status'], ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Coding apps share their kind of return address, so each is listed by the
     * name it gives itself. It is only a label.
     *
     * @since 0.25.0
     */
    private function nameAfterApp(PersonalAccessToken $token, mixed $app): void
    {
        if ($token->getAttribute('client') !== 'desktop' || ! is_array($app)) {
            return;
        }

        $name = $app['title'] ?? $app['name'] ?? null;
        $name = is_string($name) ? Str::limit(Str::squish((string) preg_replace('/\p{C}+/u', ' ', $name)), 60, '') : '';

        if ($name !== '') {
            $token->forceFill(['name' => $name])->save();
        }
    }
}
