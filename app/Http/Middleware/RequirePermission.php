<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A screen the signed-in user may not use is not there. Guests are left for
 * the sign-in middleware. With a mode, only that route mode is guarded.
 *
 * @since 0.23.0
 */
class RequirePermission
{
    /**
     * @since 0.23.0
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permission, ?string $mode = null): Response
    {
        abort_if($request->user() !== null
            && ($mode === null || $request->route('mode') === $mode)
            && ! $request->user()->can($permission), 404);

        return $next($request);
    }
}
