<?php

namespace App\Http\Controllers;

use App\Models\ReadingList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * Turning a list's public page on and off.
 *
 * @since 0.22.0
 */
class SharingController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function store(ReadingList $list): RedirectResponse
    {
        if ($list->share_token === null) {
            $list->forceFill(['share_token' => Str::random(40)])->save();
        }

        return redirect()->route('lists.show', $list)->with('status', 'Anyone with the public link can now see this list\'s titles and links.');
    }

    /**
     * @since 0.22.0
     */
    public function destroy(ReadingList $list): RedirectResponse
    {
        $list->forceFill(['share_token' => null])->save();

        return redirect()->route('lists.show', $list)->with('status', 'The public link no longer works.');
    }
}
