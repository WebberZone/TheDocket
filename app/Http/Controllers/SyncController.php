<?php

namespace App\Http\Controllers;

use App\Jobs\SyncHighlights;
use Illuminate\Http\RedirectResponse;

/**
 * Send highlights without waiting for the hour.
 *
 * @since 0.22.0
 */
class SyncController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function now(): RedirectResponse
    {
        SyncHighlights::dispatch();

        return redirect()->route('settings.show', 'sync')->with('status', 'Sending started.');
    }
}
