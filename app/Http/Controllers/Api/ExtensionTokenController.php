<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ExtensionPairing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * An extension trades its code for a token, and gives the token up again.
 *
 * @since 0.22.0
 */
class ExtensionTokenController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function store(Request $request, ExtensionPairing $pairing): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:128'],
            'code_verifier' => ['required', 'string', 'regex:/^[A-Za-z0-9._~-]{43,128}\z/'],
            'redirect_uri' => ['required', 'string', 'max:2048'],
        ]);

        $token = $pairing->exchange($data['code'], $data['code_verifier'], $data['redirect_uri']);

        if ($token === null) {
            return response()->json(['message' => 'The connection request has expired or is not valid. Connect again.'], 400);
        }

        return response()->json(['token' => $token->plainTextToken], 201, ['Cache-Control' => 'no-store']);
    }

    /**
     * Disconnect: only the extension token that is asking.
     *
     * @since 0.22.0
     */
    public function destroy(Request $request): JsonResponse
    {
        // A signed-in browser reaching this route has no token to give up.
        $token = PersonalAccessToken::findToken((string) $request->bearerToken());

        abort_if($token?->getAttribute('client') === null, 403);
        $token->delete();

        return response()->json(null, 204);
    }
}
