<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Whether this browser shows item lists as a list or a grid.
 *
 * @since 0.23.0
 */
class LayoutController extends Controller
{
    public const COOKIE = 'docket_layout';

    /**
     * @since 0.23.0
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['layout' => ['required', Rule::in(['grid', 'list'])]]);

        return back()->withCookie(cookie()->forever(self::COOKIE, $data['layout']));
    }
}
