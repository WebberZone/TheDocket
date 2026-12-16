<?php

namespace App\Http\Controllers;

use App\Services\GitHubReleaseUpdater;
use App\Services\UpdateProgress;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Drives an in-app update one step per request, so no PHP command-line
 * binary is needed: "start" downloads, verifies and swaps the files, then
 * "finish" is a fresh request running the new code, which migrates and
 * checks it in-process. Registered outside the web middleware (see
 * bootstrap/app.php) because Docket is in maintenance mode between the two;
 * the unguessable run token is the credential, as for the status route.
 *
 * @since 0.21.1
 */
class UpdateRunController extends Controller
{
    public function start(string $token, UpdateProgress $progress, GitHubReleaseUpdater $updater): JsonResponse
    {
        $run = $progress->read();

        if ($run === null || ! preg_match('/^\d+\.\d+\.\d+$/', $run['version']) || ! $progress->claim($token)) {
            return $this->answer(['state' => 'unavailable'], 409);
        }

        try {
            $updater->prepare($run['version'], $progress);
        } catch (Throwable) {
            // Already recorded on the run, with its trace in the log.
        }

        return $this->answer(['state' => $progress->forToken($token)['state'] ?? 'unknown']);
    }

    public function finish(string $token, UpdateProgress $progress, GitHubReleaseUpdater $updater): JsonResponse
    {
        if (! $progress->resume($token)) {
            return $this->answer(['state' => 'unavailable'], 409);
        }

        try {
            $updater->resume($progress);
        } catch (Throwable) {
            // Already recorded on the run, with its trace in the log.
        }

        return $this->answer(['state' => $progress->forToken($token)['state'] ?? 'unknown']);
    }

    /** @param array<string, mixed> $body */
    private function answer(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
