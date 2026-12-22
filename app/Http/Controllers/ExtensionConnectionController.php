<?php

namespace App\Http\Controllers;

use App\Services\ExtensionPairing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The approval page a browser extension opens.
 *
 * @since 0.22.0
 */
class ExtensionConnectionController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function show(Request $request): View
    {
        $data = $this->validated($request);

        return view('extensions.connect', ['data' => $data, 'browser' => ExtensionPairing::CLIENTS[$data['client']]]);
    }

    /**
     * @since 0.22.0
     */
    public function store(Request $request, ExtensionPairing $pairing): RedirectResponse
    {
        $data = $this->validated($request);
        $answer = ['error' => 'access_denied'];

        if ($request->boolean('allow')) {
            $name = trim((string) $request->validate(['name' => ['nullable', 'string', 'max:100']])['name']);
            $name = $name !== '' ? $name : ExtensionPairing::CLIENTS[$data['client']].' add-on';
            $answer = ['code' => $pairing->approve($request->user(), $data['client'], $name, $data['code_challenge'], $data['redirect_uri'])];
        }

        // In the fragment, so it reaches no server log.
        return redirect()->away($data['redirect_uri'].'#'.http_build_query($answer + ['state' => $data['state']]));
    }

    /**
     * Where the browser lands; the extension reads the address and closes it.
     *
     * @since 0.22.0
     */
    public function connected(): Response
    {
        return response()->view('extensions.connected')
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * A request that is wrong in any part is refused, never redirected.
     *
     * @return array{client: string, code_challenge: string, code_challenge_method: string, redirect_uri: string, state: string}
     */
    private function validated(Request $request): array
    {
        try {
            /** @var array{client: string, code_challenge: string, code_challenge_method: string, redirect_uri: string, state: string} */
            return validator($request->all(), [
                'client' => ['required', 'string', Rule::in(array_keys(ExtensionPairing::CLIENTS))],
                'code_challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}\z/'],
                'code_challenge_method' => ['required', 'string', 'in:S256'],
                'redirect_uri' => ['required', 'string', Rule::in([route('extensions.connected')])],
                'state' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}\z/'],
            ])->validate();
        } catch (ValidationException) {
            abort(400, 'This connection request is not valid. Start again from the extension settings.');
        }
    }
}
