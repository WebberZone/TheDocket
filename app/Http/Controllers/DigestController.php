<?php

namespace App\Http\Controllers;

use App\Services\DailyEmail;
use App\Services\Digest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The daily digest's choices.
 *
 * @since 0.22.0
 */
class DigestController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function update(Request $request, Digest $digest, DailyEmail $email): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(Digest::MODES)],
            'tag_id' => ['nullable', 'required_if:mode,tag', 'integer', 'exists:tags,id'],
            'email' => ['nullable', 'boolean'],
            'hour' => ['nullable', 'integer', 'between:0,23'],
        ]);
        if (isset($data['hour']) && $email->allowed()) {
            $email->save((int) $data['hour']);
        }

        $digest->save($data['mode'], isset($data['tag_id']) ? (int) $data['tag_id'] : null, $request->boolean('email'));

        $unsent = $digest->preferences()['email'] && config('mail.default') === 'log';

        return redirect()->route('dashboard')->with('status', 'Daily digest saved.'.($unsent ? ' Outgoing email is not set up, so no email is sent until it is.' : ''));
    }
}
