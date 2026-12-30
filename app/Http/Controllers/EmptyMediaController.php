<?php

namespace App\Http\Controllers;

use App\Services\ItemImageManager;
use App\Services\MediaOptimizationBatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Removes every saved image, once the password is given.
 *
 * @since 0.29.0
 */
class EmptyMediaController extends Controller
{
    /**
     * @since 0.29.0
     */
    public function __invoke(Request $request, ItemImageManager $manager, MediaOptimizationBatch $batch): RedirectResponse
    {
        $request->validateWithBag('emptyMedia', ['password' => ['required', 'string', 'current_password']]);
        $back = redirect()->route('media.index');

        if ($batch->status()['running'] ?? false) {
            return $back->with('error', __('Images are being optimized. Try again when that has finished.'));
        }

        ['removed' => $removed, 'remaining' => $remaining] = $manager->removeAll();

        return $remaining === 0
            ? $back->with('status', __('Media library emptied. Images removed: :count.', ['count' => number_format($removed)]))
            : $back->with('error', __('Images removed: :removed. Still saved: :remaining. Articles still being fetched are skipped. Empty the library again to finish.', [
                'removed' => number_format($removed), 'remaining' => number_format($remaining),
            ]));
    }
}
