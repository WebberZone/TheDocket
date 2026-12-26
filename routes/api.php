<?php

use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\ExtensionTokenController;
use App\Http\Controllers\Api\HighlightNotesController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\EmailInboundController;
use App\Http\Controllers\WebCronController;
use App\Http\Middleware\GuardMcp;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API
|--------------------------------------------------------------------------
|
| Authenticated with personal access tokens (Laravel Sanctum) created on
| the Settings page: send "Authorization: Bearer <token>". Used by the iOS
| Shortcut, and open to browser extensions and anything else later.
|
*/

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::post('items', [ItemController::class, 'store'])->name('api.items.store');
    Route::get('highlights/notes', HighlightNotesController::class)->name('api.highlights.notes')->middleware('feature:highlight-sync');
    Route::delete('extensions/token', [ExtensionTokenController::class, 'destroy'])->name('api.extensions.disconnect');
});

// A browser extension has no token yet: the one-time code and its PKCE
// verifier are the credentials.
Route::post('extensions/token', [ExtensionTokenController::class, 'store'])
    ->middleware('throttle:10,1,extension-token')
    ->name('api.extensions.token');

// No token yet: the one-time code and its PKCE verifier are the token endpoint's credentials.
Route::post('assistants/register', [AssistantController::class, 'register'])
    ->middleware('throttle:10,1,assistant-register')
    ->name('api.assistants.register');
Route::post('assistants/token', [AssistantController::class, 'token'])
    ->middleware(['throttle:10,1,assistant-token', 'feature:assistants'])
    ->name('api.assistants.token');
Route::post('mcp', McpController::class)
    ->middleware([GuardMcp::class, 'auth:sanctum', 'throttle:api', 'feature:assistants'])
    ->name('api.mcp');

// Email capture: the mail route's intake token is the only credential.
Route::post('email', EmailInboundController::class)
    ->middleware('throttle:30,1,email-inbound')
    ->name('email.inbound')->middleware('feature:email');

// Web cron for hosts without a crontab: a pinger hits this every minute.
// Unauthenticated by design — the URL's token is the secret — and it runs
// without the 'web' group, so no session or cookies are ever set.
Route::get('cron/{token}', WebCronController::class)
    ->middleware(['self-hosted', 'throttle:10,1'])
    ->name('cron.run');
