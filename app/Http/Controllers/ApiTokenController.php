<?php

namespace App\Http\Controllers;

use App\Enums\SettingsSection;
use App\Http\Controllers\Api\HighlightNotesController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Personal API tokens (Laravel Sanctum) for POST /api/items. The plain
 * token is shown once, straight after creation; only its hash is stored.
 */
class ApiTokenController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'read_highlights' => ['nullable', 'boolean'],
        ]);

        $token = $request->user()->createToken($data['name'], $request->boolean('read_highlights') ? ['items:save', HighlightNotesController::ABILITY] : ['items:save']);

        return redirect()->route('settings.show', SettingsSection::Security)
            ->with('status', "Token \"{$data['name']}\" created. Copy it now: it will not be shown again.")
            ->with('plain_token', $token->plainTextToken);
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $request->user()->tokens()->whereKey($token)->delete();

        return redirect()->route('settings.show', SettingsSection::Security)->with('status', 'Token revoked.');
    }
}
