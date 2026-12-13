<?php

namespace App\Http\Controllers;

use App\Services\ItemImageManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MediaDeletionController extends Controller
{
    public function __invoke(Request $request, ItemImageManager $manager): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:48'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $removed = $manager->removeMediaIds($validated['ids']);

        return redirect()->back()->with(
            $removed ? 'status' : 'error',
            $removed
                ? __('Selected images removed.')
                : __('Some files could not be removed. Try removing them again.')
        );
    }
}
