<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\ItemImageManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ItemImageManagementController extends Controller
{
    public function show(Item $item, ItemImageManager $manager): View
    {
        $inventory = $manager->listing($item);

        return view('items.images', [
            'item' => $item,
            'images' => $inventory['images'],
            'totalBytes' => $inventory['totalBytes'],
        ]);
    }

    public function destroy(Request $request, Item $item, ItemImageManager $manager, ?string $filename = null): RedirectResponse
    {
        $removed = $manager->remove($item, $filename);

        $back = $request->input('return') === 'reader' ? 'items.show' : 'items.images';

        return redirect()->route($back, $item)->with(
            $removed ? 'status' : 'error',
            $removed
                ? ($filename === null ? __('All images removed.') : __('Image removed.'))
                : __('Some files could not be removed. Try removing the unused images again.')
        );
    }
}
