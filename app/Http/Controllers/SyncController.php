<?php

namespace App\Http\Controllers;

use App\Jobs\SyncHighlights;
use App\Services\Sync\SyncSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Highlight sync settings.
 *
 * @since 0.22.0
 */
class SyncController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function update(Request $request, SyncSettings $settings): RedirectResponse
    {
        $token = ['nullable', 'string', 'max:512', 'regex:/^[\x21-\x7e]+$/'];
        $data = $request->validate([
            'readwise' => ['nullable', 'boolean'],
            'notion' => ['nullable', 'boolean'],
            'obsidian' => ['nullable', 'boolean'],
            'notion_parent' => ['nullable', 'string', 'max:2048'],
            'readwise_token' => $token,
            'notion_token' => $token,
        ]);
        $parent = null;

        if (filled($data['notion_parent'] ?? null)) {
            // A page link ends in its 32-character ID.
            $path = str_replace('-', '', (string) parse_url($data['notion_parent'], PHP_URL_PATH));

            if (preg_match('/([a-f0-9]{32})\/?\z/i', $path, $match) !== 1) {
                throw ValidationException::withMessages(['notion_parent' => 'Paste the link to a Notion page, or its ID.']);
            }

            $parent = strtolower($match[1]);
        }

        $settings->save(
            ['readwise' => $request->boolean('readwise'), 'notion' => $request->boolean('notion'), 'obsidian' => $request->boolean('obsidian'), 'notion_parent' => $parent],
            ['readwise' => $data['readwise_token'] ?? null, 'notion' => $data['notion_token'] ?? null],
        );

        return redirect()->route('settings.show', 'sync')->with('status', 'Sync settings saved.');
    }

    /**
     * @since 0.22.0
     */
    public function removeToken(Request $request, SyncSettings $settings): RedirectResponse
    {
        $data = $request->validate(['service' => ['required', Rule::in(array_keys(SyncSettings::SERVICES))]]);
        $settings->forget($data['service']);

        return redirect()->route('settings.show', 'sync')->with('status', 'Token removed.');
    }

    /**
     * @since 0.22.0
     */
    public function now(): RedirectResponse
    {
        SyncHighlights::dispatch();

        return redirect()->route('settings.show', 'sync')->with('status', 'Sync started.');
    }
}
