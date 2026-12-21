<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes a route that belongs to whoever runs the server answer 404 in
 * hosted mode.
 *
 * @since 0.22.0
 */
class HideWhenHosted
{
    /**
     * Handle an incoming request.
     *
     * @since 0.22.0
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if((bool) config('docket.hosted'), 404);

        return $next($request);
    }
}
