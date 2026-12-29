<?php

namespace App\Http\Controllers;

use App\Models\Highlight;
use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Highlights and notes on a saved article.
 *
 * @since 0.22.0
 */
class HighlightController extends Controller
{
    /**
     * Called by the reader's script, which adds the entry without reloading.
     *
     * @since 0.22.0
     */
    public function store(Request $request, Item $item): JsonResponse
    {
        $data = $request->validate([
            'quote' => ['required', 'string', 'max:'.Highlight::MAX_QUOTE],
            'prefix' => ['nullable', 'string', 'max:'.Highlight::MAX_CONTEXT],
            'suffix' => ['nullable', 'string', 'max:'.Highlight::MAX_CONTEXT],
            'note' => ['nullable', 'string', 'max:'.Highlight::MAX_NOTE],
        ], ['quote.required' => 'The highlighted passage could not be read.']);

        $highlight = $item->addHighlight($data, replaceNote: true);

        if ($highlight === null) {
            return response()->json(['message' => 'This article has as many highlights as it can hold.'], 422);
        }

        return response()->json([
            'id' => $highlight->id,
            'html' => view('items.partials.highlight', ['item' => $item, 'highlight' => $highlight])->render(),
        ], 201);
    }

    /**
     * @since 0.22.0
     */
    public function update(Request $request, Item $item, Highlight $highlight): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:'.Highlight::MAX_NOTE]]);

        $highlight->update(['note' => $data['note'] ?? null]);

        return redirect()->to(route('items.show', $item).'#highlight-'.$highlight->id)->with('status', 'Note saved.');
    }

    /**
     * @since 0.22.0
     */
    public function destroy(Request $request, Item $item, Highlight $highlight): JsonResponse|RedirectResponse
    {
        $highlight->delete();

        if ($request->expectsJson()) {
            return response()->json(['id' => $highlight->id]);
        }

        return redirect()->to(route('items.show', $item).'#highlights')->with('status', 'Highlight deleted.');
    }
}
