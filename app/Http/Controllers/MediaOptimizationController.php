<?php

namespace App\Http\Controllers;

use App\Services\MediaOptimizationBatch;
use App\Services\WebpEncoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MediaOptimizationController extends Controller
{
    public function store(Request $request, MediaOptimizationBatch $batch, WebpEncoder $encoder): RedirectResponse
    {
        if (! $encoder->available()) {
            return back()->with('error', __('WebP optimisation needs GD with WebP support.'));
        }

        $started = match ($request->route()->getName()) {
            'media.optimize.all' => $batch->start(null),
            'media.optimize.retry' => $batch->retry(),
            default => $batch->start($request->validate([
                'ids' => ['required', 'array', 'min:1', 'max:48'],
                'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            ])['ids']),
        };

        return $started ? back() : back()->with('error', __('Could not start optimisation. Check the current batch and try again.'));
    }

    public function status(MediaOptimizationBatch $batch): JsonResponse
    {
        return response()->json($batch->status(), 200, ['Cache-Control' => 'no-store']);
    }
}
