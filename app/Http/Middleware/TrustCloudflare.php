<?php

namespace App\Http\Middleware;

use App\Support\Cloudflare;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Applies the "Docket is behind Cloudflare" setting: adds Cloudflare's
 * edge ranges to the trusted proxies, so the visitor's address and the
 * HTTPS scheme are read from Cloudflare's forwarded headers.
 *
 * Runs before the framework's TrustProxies, and only reads the setting
 * when the request actually comes from a Cloudflare edge, so direct
 * traffic costs nothing extra.
 */
class TrustCloudflare
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Cloudflare::isEdge($request->server->get('REMOTE_ADDR')) && $this->enabled()) {
            $proxies = config('trustedproxy.proxies');

            if (! is_string($proxies)) {
                config(['trustedproxy.proxies' => array_values(array_unique([...($proxies ?? []), ...Cloudflare::IP_RANGES]))]);
            }
        }

        return $next($request);
    }

    private function enabled(): bool
    {
        // The server's edge is not a library's to configure.
        if (config('docket.hosted')) {
            return false;
        }

        try {
            return (bool) settings('network.behind_cloudflare');
        } catch (Throwable) {
            // No database yet (the installer): nothing to apply.
            return false;
        }
    }
}
