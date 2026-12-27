<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ContentSecurityPolicy;
use App\Services\Assistants\AssistantOAuth;
use App\Services\Assistants\OrganizingTools;
use App\Services\ExtensionPairing;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The approval page an AI assistant opens (OAuth authorization endpoint).
 *
 * @since 0.24.0
 */
class AssistantConnectionController extends Controller
{
    /**
     * @since 0.24.0
     */
    public function show(Request $request): View
    {
        $data = $this->validated($request);

        // Browsers hold the redirect after the form to form-action too.
        $request->attributes->set(ContentSecurityPolicy::FORM_ACTION, AssistantOAuth::formActions($data['redirect_uri']));

        return view('assistants.connect', ['data' => $data, 'client' => $data['client_id'], 'writable' => app(OrganizingTools::class)->offered($request->user())]);
    }

    /**
     * @since 0.24.0
     */
    public function store(Request $request, ExtensionPairing $pairing): RedirectResponse
    {
        $data = $this->validated($request);
        $client = $data['client_id'];

        $answer = $request->boolean('allow')
            ? ['code' => $pairing->approve($request->user(), $client, ExtensionPairing::ASSISTANTS[$client], $data['code_challenge'], $data['redirect_uri'], $request->boolean('write') && app(OrganizingTools::class)->offered($request->user()))]
            : ['error' => 'access_denied'];

        return redirect()->away($data['redirect_uri'].'?'.http_build_query($answer + ['state' => $data['state'], 'iss' => AssistantOAuth::issuer()]))
            ->withHeaders(['Cache-Control' => 'no-store']);
    }

    /**
     * A request that is wrong in any part is refused, never redirected.
     *
     * @since 0.24.0
     *
     * @return array{response_type: string, client_id: string, redirect_uri: string, code_challenge: string, code_challenge_method: string, state: string, resource?: string}
     */
    private function validated(Request $request): array
    {
        $redirectUri = $request->input('redirect_uri');
        $client = is_string($redirectUri) ? AssistantOAuth::clientFor($redirectUri) : null;
        $refusal = 'This connection request is not valid. Start again from your assistant.';
        abort_if($client === null, 400, $refusal);

        try {
            /** @var array{response_type: string, client_id: string, redirect_uri: string, code_challenge: string, code_challenge_method: string, state: string, resource?: string} */
            return validator($request->all(), [
                'response_type' => ['required', 'string', 'in:code'],
                'client_id' => ['required', 'string', 'in:'.$client],
                'redirect_uri' => ['required', 'string'],
                'code_challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}\z/'],
                'code_challenge_method' => ['required', 'string', 'in:S256'],
                'state' => ['required', 'string', 'regex:/^[\x20-\x7E]{1,1024}\z/'],
                'resource' => ['sometimes', 'required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! in_array($value, [AssistantOAuth::resource(), AssistantOAuth::resource().'/'], true)) {
                        $fail('Unknown resource.');
                    }
                }],
            ])->validate();
        } catch (ValidationException) {
            abort(400, $refusal);
        }
    }
}
