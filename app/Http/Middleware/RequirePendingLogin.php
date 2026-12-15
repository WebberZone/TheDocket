<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class RequirePendingLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $id = $session->get('login.id');
        $user = $id && $session->get('login.expires', 0) > now()->timestamp ? User::find($id) : null;

        if (! $user || ! $user->hasEnabledTwoFactorAuthentication()
            || ! hash_equals($user->challengeSignature(), (string) $session->get('login.signature'))) {
            $session->forget('login');

            return redirect()->route('login')->with('status', __('Your sign-in expired. Enter your password again.'));
        }

        if ($request->isMethod('GET')) {
            return $next($request);
        }

        // Serialise challenges so concurrent requests cannot redeem the same recovery code.
        return Cache::lock('two-factor-login:'.$id, 10)->block(5, function () use ($request, $next, $session) {
            $response = $next($request);
            if ($request->user()) {
                $session->forget('login');
            }

            return $response;
        });
    }
}
