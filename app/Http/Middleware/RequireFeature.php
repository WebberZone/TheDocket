<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use App\Services\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes a feature's route answer 404 while the feature is off. Checked per
 * request, not at registration, because routes are cached.
 *
 * @since 0.23.0
 */
class RequireFeature
{
    /**
     * @since 0.23.0
     */
    public function __construct(private readonly Features $features) {}

    /**
     * @since 0.23.0
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless($this->features->enabled(Feature::from($feature)), 404);

        return $next($request);
    }
}
