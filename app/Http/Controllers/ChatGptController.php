<?php

namespace App\Http\Controllers;

use App\Services\Ai\ChatGpt\ChatGptException;
use App\Services\Ai\ChatGptAccount;
use App\Services\Ai\Providers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The two steps of signing in with ChatGPT: open OpenAI, then paste back the
 * address it sends the browser to.
 *
 * @since 0.23.0
 */
class ChatGptController extends Controller
{
    private const SESSION_KEY = 'chatgpt.authorize_url';

    /**
     * @since 0.23.0
     */
    public function start(Request $request, Providers $providers): RedirectResponse
    {
        $provider = $this->provider($providers);

        try {
            $request->session()->put(self::SESSION_KEY, $provider->start($request->boolean('switch')));
        } catch (ChatGptException $e) {
            return $this->back()->withErrors(['address' => $e->getMessage()], 'connection-chatgpt');
        }

        return $this->back();
    }

    /**
     * @since 0.23.0
     */
    public function finish(Request $request, Providers $providers): RedirectResponse
    {
        $provider = $this->provider($providers);
        $address = $request->input('secret.address');

        try {
            $provider->finish(is_string($address) ? $address : '');
        } catch (ChatGptException $e) {
            // Once the attempt is used up, its link no longer works.
            if (! $provider->account()->pending()) {
                $request->session()->forget(self::SESSION_KEY);
            }

            return $this->back()->withErrors(['address' => $e->getMessage()], 'connection-chatgpt');
        }

        $request->session()->forget(self::SESSION_KEY);

        return $this->back()->with('status', 'ChatGPT account is connected.');
    }

    private function provider(Providers $providers): ChatGptAccount
    {
        $provider = $providers->find('chatgpt');
        abort_unless($provider instanceof ChatGptAccount, 404);

        return $provider;
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('settings.show', 'ai').'#connection-chatgpt')->with('connection', 'chatgpt');
    }
}
