<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Services\Assistants\AssistantOAuth;
use App\Services\ExtensionPairing;
use App\Services\Features;
use Illuminate\Http\JsonResponse;

/**
 * Tells an assistant how to sign in (RFC 9728 and RFC 8414). Reads no
 * database, session or setting.
 *
 * @since 0.24.0
 */
class AssistantMetadataController extends Controller
{
    /**
     * @since 0.24.0
     */
    public function resource(Features $features): JsonResponse
    {
        abort_unless($features->available(Feature::Assistants), 404);

        return response()->json([
            'resource' => AssistantOAuth::resource(),
            'authorization_servers' => [AssistantOAuth::issuer()],
            'scopes_supported' => [ExtensionPairing::LIBRARY_READ, ExtensionPairing::LIBRARY_WRITE],
            'bearer_methods_supported' => ['header'],
        ]);
    }

    /**
     * @since 0.24.0
     */
    public function server(Features $features): JsonResponse
    {
        abort_unless($features->available(Feature::Assistants), 404);

        return response()->json([
            'issuer' => AssistantOAuth::issuer(),
            'authorization_endpoint' => route('assistants.connect'),
            'token_endpoint' => route('api.assistants.token'),
            'registration_endpoint' => route('api.assistants.register'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => [ExtensionPairing::LIBRARY_READ, ExtensionPairing::LIBRARY_WRITE],
            'authorization_response_iss_parameter_supported' => true,
        ]);
    }
}
