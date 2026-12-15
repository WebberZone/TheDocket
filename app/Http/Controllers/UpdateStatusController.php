<?php

namespace App\Http\Controllers;

use App\Services\UpdateProgress;
use Illuminate\Http\JsonResponse;

/**
 * How far an update has got, for the Tools update screen. Registered
 * outside the web middleware (see bootstrap/app.php): it must keep answering
 * while Docket is in maintenance mode, so it touches no session or database.
 *
 * @since 0.20.2
 */
class UpdateStatusController extends Controller
{
    public function __invoke(string $token, UpdateProgress $progress): JsonResponse
    {
        $run = $progress->forToken($token);

        return response()
            ->json($run ?? ['state' => 'unknown'], $run === null ? 404 : 200)
            ->header('Cache-Control', 'no-store, private');
    }
}
