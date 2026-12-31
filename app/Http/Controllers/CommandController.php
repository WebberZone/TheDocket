<?php

namespace App\Http\Controllers;

use App\Support\CommandPalette;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Feeds the command palette, which asks only when it is first opened.
 *
 * @since 0.31.0
 */
class CommandController extends Controller
{
    /**
     * @since 0.31.0
     */
    public function __invoke(Request $request, CommandPalette $palette): JsonResponse
    {
        return response()->json(['commands' => array_values($palette->commands($request->user()))]);
    }
}
