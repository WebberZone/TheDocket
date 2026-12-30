<?php

use App\Contracts\LibraryResolver;
use App\Http\Controllers\AssistantMetadataController;
use App\Http\Controllers\UpdateRunController;
use App\Http\Controllers\UpdateStatusController;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EnsureNotInstalled;
use App\Http\Middleware\GuardMcp;
use App\Http\Middleware\HideWhenHosted;
use App\Http\Middleware\RequireFeature;
use App\Http\Middleware\RequirePassword;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustCloudflare;
use App\Services\Libraries;
use App\Support\AddonApplication;
use App\Support\Theme;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Webauthn\Exception\WebauthnException;

return AddonApplication::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Public pages have no session, so they set no cookie.
            Route::middleware([SecurityHeaders::class, ContentSecurityPolicy::class])
                ->group(base_path('routes/public.php'));

            // Read before there is a token, so no session, cookie or database.
            Route::middleware(SecurityHeaders::class)->controller(AssistantMetadataController::class)->group(function (): void {
                Route::get('.well-known/oauth-protected-resource/{path?}', 'resource')
                    ->where('path', 'api/mcp')
                    ->name('assistants.metadata.resource');
                Route::get('.well-known/oauth-authorization-server', 'server')->name('assistants.metadata.server');
            });

            // The web installer runs before the app is usable — the
            // database (and with it the session store) may not exist yet —
            // so its routes deliberately skip the 'web' middleware group.
            Route::middleware([HideWhenHosted::class, EnsureNotInstalled::class, SecurityHeaders::class, ContentSecurityPolicy::class])
                ->group(base_path('routes/install.php'));

            // The update screen keeps asking how far an update has got while
            // Docket is in maintenance mode and its database file is being
            // replaced, so this one route skips the session, auth and the
            // database; the unguessable run token is its only credential.
            Route::middleware([HideWhenHosted::class, SecurityHeaders::class])
                ->get('tools/updates/status/{token}', UpdateStatusController::class)
                ->where('token', '[a-f0-9]{40}')
                ->name('tools.updates.status');

            // The two halves of an update; see UpdateRunController.
            Route::middleware([HideWhenHosted::class, SecurityHeaders::class])->group(function (): void {
                Route::post('tools/updates/run/{token}/start', [UpdateRunController::class, 'start'])
                    ->where('token', '[a-f0-9]{40}')
                    ->name('tools.updates.start');
                Route::post('tools/updates/run/{token}/finish', [UpdateRunController::class, 'finish'])
                    ->where('token', '[a-f0-9]{40}')
                    ->name('tools.updates.finish');
            });
        },
    )
    // Before any provider boots, so nothing reads the database ahead of the choice.
    ->booting(function (Application $app): void {
        if ($app->bound(LibraryResolver::class)) {
            $app->make(Libraries::class)->boot();
        }
    })
    ->withMiddleware(function (Middleware $middleware): void {
        // Set by the browser, and read by pages that have no session.
        $middleware->encryptCookies(except: [Theme::COOKIE]);

        // Which proxies to trust is config/trustedproxy.php
        // (DOCKET_TRUSTED_PROXIES), plus Cloudflare's edges when the
        // "behind Cloudflare" setting is on (TrustCloudflare). From them,
        // only the client address and scheme are taken: X-Forwarded-Host
        // can come straight from the visitor through a CDN and would
        // poison generated URLs.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->prepend(TrustCloudflare::class);

        $middleware->alias(['password.confirm' => RequirePassword::class, 'self-hosted' => HideWhenHosted::class, 'feature' => RequireFeature::class, 'permission' => RequirePermission::class]);
        // A hidden route is a 404 for everyone, not a sign-in or password prompt first.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: HideWhenHosted::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: RequireFeature::class);
        // The feature switch reads settings, which a hosted request with no token has none of.
        $middleware->prependToPriorityList(before: RequireFeature::class, prepend: GuardMcp::class);
        // After sign-in, and before a password is asked for something denied anyway.
        $middleware->appendToPriorityList(after: AuthenticatesRequests::class, append: RequirePermission::class);
        $middleware->appendToPriorityList(after: RequirePermission::class, append: RequirePassword::class);

        $middleware->preventRequestsDuringMaintenance(except: ['tools/updates/status/*', 'tools/updates/run/*']);

        // Spaces around a highlight's surrounding text are what anchor it.
        $middleware->trimStrings(except: ['prefix', 'suffix']);

        $middleware->web(append: [SecurityHeaders::class, ContentSecurityPolicy::class]);
        $middleware->api(append: SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['access_key_id', 'secret_access_key', 'archive_password', 'api_key', 'api_keys', 'secret']);

        // The API always answers in JSON; elsewhere, the reader's fetch()
        // calls ask for it with an Accept header.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // PHP threw the upload away before the session started, so nothing
        // can be flashed: go back to the form and let it say so.
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            $route = match (true) {
                $request->is('import', 'feeds/import') => 'import.index',
                $request->is('pdfs') => 'capture.index',
                default => null,
            };

            return $route === null || $request->expectsJson() ? null : redirect()->route($route, ['too_large' => 1], 303);
        });

        // The passkey library lets a refused registration (another origin,
        // say) through as a server error.
        $exceptions->render(fn (WebauthnException $e) => response()->json(['message' => 'The passkey could not be verified.'], 422));
    })->create();
