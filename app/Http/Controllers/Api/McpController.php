<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Assistants\AssistantOAuth;
use App\Services\Assistants\LibraryTools;
use App\Services\Assistants\McpServer;
use App\Services\Assistants\OrganizingTools;
use App\Services\ExtensionPairing;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Mcp\Enums\MetaKey;
use Laravel\Mcp\Server\Middleware\ValidateMcpHeaders;
use Laravel\Mcp\Server\Transport\HttpTransport;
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
    public function __invoke(Request $request, LibraryTools $library, OrganizingTools $organizing): Response
    {
        // The ability must be named: '*', which older tokens hold, is not enough.
        $token = $request->user()?->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken && in_array(ExtensionPairing::LIBRARY_READ, $token->abilities ?? [], true), 403, 'This token may not read the library.');

        abort_if($token->getAttribute('assistant_resource') !== null && $token->getAttribute('assistant_resource') !== AssistantOAuth::resource(), 401);

        return (new ValidateMcpHeaders())->handle($request, function (Request $request) use ($token, $library, $organizing): Response {
            $transport = new HttpTransport($request);
            $server = new McpServer($transport, $library, $organizing, $organizing->granted($request->user(), $token));
            $server->start();
            $reply = $transport->run();

            if ($reply->getStatusCode() === 200) {
                $meta = $request->json('params._meta');
                $client = match ($request->json('method')) {
                    'initialize' => $request->json('params.clientInfo'),
                    'server/discover' => is_array($meta) ? ($meta[MetaKey::CLIENT_INFO->value] ?? null) : null,
                    default => null,
                };
                $this->nameAfterApp($token, $client);
            }

            $reply->headers->set('Cache-Control', 'no-store');

            return $reply;
        });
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
