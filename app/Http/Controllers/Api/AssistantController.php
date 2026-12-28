<?php

namespace App\Http\Controllers\Api;

use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Services\Assistants\AssistantOAuth;
use App\Services\Assistants\ConnectionTokens;
use App\Services\ExtensionPairing;
use App\Services\Features;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * An assistant registers, then trades its code for a token.
 *
 * @since 0.24.0
 */
class AssistantController extends Controller
{
    /**
     * Dynamic client registration (RFC 7591). Nothing is stored: the client
     * id is the kind of client its redirect addresses belong to.
     *
     * @since 0.24.0
     */
    public function register(Request $request, Features $features): JsonResponse
    {
        abort_unless($features->available(Feature::Assistants), 404);

        $uris = $request->input('redirect_uris');
        $clients = [];

        if (is_array($uris) && array_is_list($uris) && count($uris) <= 10) {
            foreach ($uris as $uri) {
                $clients[] = is_string($uri) ? AssistantOAuth::registrable($uri) : null;
            }
        }

        $client = count(array_unique($clients)) === 1 ? $clients[0] : null;

        if ($client === null) {
            return $this->refuse('invalid_redirect_uri');
        }

        $name = $request->input('client_name');

        return response()->json([
            'client_id' => $client,
            'client_name' => is_string($name) && $name !== '' ? mb_substr($name, 0, 100) : ExtensionPairing::ASSISTANTS[$client],
            'redirect_uris' => $uris,
            'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
        ], 201, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    /**
     * The token endpoint, with errors in OAuth's form.
     *
     * @since 0.24.0
     */
    public function token(Request $request, ExtensionPairing $pairing, ConnectionTokens $connections): JsonResponse
    {
        $grant = $request->input('grant_type');

        if (! is_string($grant)) {
            return $this->refuse('invalid_request');
        }

        if (! in_array($grant, ['authorization_code', 'refresh_token'], true)) {
            return $this->refuse('unsupported_grant_type');
        }

        $clientId = $request->input('client_id');
        $resource = $request->input('resource');
        if ($clientId !== null && (! is_string($clientId) || ! array_key_exists($clientId, ExtensionPairing::ASSISTANTS))) {
            return $this->refuse('invalid_client');
        }
        if ($resource !== null && (! is_string($resource) || ! in_array($resource, [AssistantOAuth::resource(), AssistantOAuth::resource().'/'], true))) {
            return $this->refuse('invalid_target');
        }

        if ($grant === 'refresh_token') {
            return $clientId === null ? $this->refuse('invalid_request') : $this->refresh($request, $connections, $clientId);
        }

        $code = $request->input('code');
        $verifier = $request->input('code_verifier');
        $redirectUri = $request->input('redirect_uri');

        if (! is_string($code) || strlen($code) > 128 || ! is_string($verifier) || preg_match('/^[A-Za-z0-9._~-]{43,128}\z/', $verifier) !== 1 || ! is_string($redirectUri) || strlen($redirectUri) > 2048) {
            return $this->refuse('invalid_request');
        }

        $response = DB::transaction(function () use ($pairing, $connections, $code, $verifier, $redirectUri, $clientId): ?array {
            $token = $pairing->exchange($code, $verifier, $redirectUri, array_keys(ExtensionPairing::ASSISTANTS), $clientId, AssistantOAuth::resource());

            return $token === null ? null : $connections->start($token, AssistantOAuth::resource());
        });

        return $response === null ? $this->refuse('invalid_grant') : response()->json($response, 200, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    private function refresh(Request $request, ConnectionTokens $connections, string $client): JsonResponse
    {
        $token = $request->input('refresh_token');
        if (! is_string($token) || strlen($token) > 128) {
            return $this->refuse('invalid_request');
        }
        // An existing grant can be renewed, not changed; changing permissions
        // requires the owner to authorize a new connection.
        $scope = $request->input('scope');
        if ($scope !== null) {
            if (! is_string($scope) || strlen($scope) > 200) {
                return $this->refuse('invalid_scope');
            }
            $scopes = array_unique(explode(' ', trim($scope)));
            sort($scopes);
            $scope = implode(' ', $scopes);
            if (! in_array($scope, [ExtensionPairing::LIBRARY_READ, ExtensionPairing::LIBRARY_READ.' '.ExtensionPairing::LIBRARY_WRITE], true)) {
                return $this->refuse('invalid_scope');
            }
        }

        $response = $connections->refresh($token, $client, AssistantOAuth::resource(), $scope);

        return $response === null ? $this->refuse('invalid_grant') : response()->json($response, 200, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    /**
     * An error in the form OAuth clients expect.
     *
     * @since 0.24.0
     */
    private function refuse(string $error): JsonResponse
    {
        return response()->json(['error' => $error], 400, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }
}
