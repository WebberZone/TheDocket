<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword as BaseRequirePassword;
use Illuminate\Http\Request;

/**
 * "Sudo mode" for the routes that hand out lasting access or replace code:
 * API tokens, credentials, the updater, maintenance tools and exports. A
 * stolen session cookie alone cannot use them without the password.
 *
 * Laravel's middleware sends the visitor back to the guarded URL after
 * confirming, which works for a page but not for a form post: the browser
 * would GET a POST-only route. Here a guarded form submission returns to
 * the page the form was on instead, with a note to submit it again.
 */
class RequirePassword extends BaseRequirePassword
{
    /**
     * @param  Request  $request
     */
    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null)
    {
        if ($request->isMethodSafe() || $request->expectsJson() || ! $this->shouldConfirmPassword($request, $passwordTimeoutSeconds)) {
            return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
        }

        $request->session()->put('url.intended', $this->formPage($request));

        return redirect()
            ->route($redirectToRoute ?: 'password.confirm')
            ->with('status', 'Confirm your password, then submit the form again.');
    }

    /**
     * Whether the password was confirmed recently enough for a guarded form.
     *
     * @since 0.23.0
     */
    public static function recentlyConfirmed(): bool
    {
        return time() - (int) session('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout');
    }

    /**
     * The same-origin page that submitted the form, or the home page.
     */
    protected function formPage(Request $request): string
    {
        $previous = url()->previous();
        $root = $request->root();

        return str_starts_with($previous, $root.'/') || $previous === $root
            ? $previous
            : route('items.index');
    }
}
