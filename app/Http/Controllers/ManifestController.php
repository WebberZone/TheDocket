<?php

namespace App\Http\Controllers;

use App\Support\Branding;
use Illuminate\Http\JsonResponse;

/**
 * The web app manifest. Browsers ask for it without cookies, so it is public.
 *
 * @since 0.23.0
 */
class ManifestController extends Controller
{
    /**
     * @since 0.23.0
     */
    public function __invoke(): JsonResponse
    {
        return response()->json(Branding::manifest(), headers: ['Content-Type' => 'application/manifest+json'], options: JSON_UNESCAPED_SLASHES);
    }
}
