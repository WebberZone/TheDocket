<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use App\Services\Assistants\AssistantOAuth;
use App\Services\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What the MCP address checks before signing in: where a browser is calling
 * from, and, on every refusal to sign in, where to start doing so.
 *
 * @since 0.24.0
 */
class GuardMcp
{
    private const ORIGINS = ['https://claude.ai', 'https://claude.com', 'https://chatgpt.com'];

    /**
     * @since 0.24.0
     */
    public function __construct(private readonly Features $features) {}

    /**
     * @since 0.24.0
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== $request->getSchemeAndHttpHost() && ! in_array($origin, self::ORIGINS, true), 403, 'This origin may not call the server.');
        abort_unless($this->features->available(Feature::Assistants), 404);

        // A hosted request with no token names no library, so nothing may be read for it.
        $response = config('docket.hosted') && $request->bearerToken() === null
            ? response()->json(['message' => 'Unauthenticated.'], 401)
            : $next($request);

        if ($response->getStatusCode() === 401) {
            $response->headers->set('WWW-Authenticate', 'Bearer resource_metadata="'.AssistantOAuth::resourceMetadataUrl().'"');
        }

        return $response;
    }
}
