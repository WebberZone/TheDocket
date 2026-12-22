<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Services\HighlightsMarkdown;
use App\Services\Sync\SyncSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Highlights as one Markdown note per article, for the script that writes
 * them into an Obsidian vault.
 *
 * @since 0.22.0
 */
class HighlightNotesController extends Controller
{
    private const PAGE = 100;

    /**
     * GET /api/highlights/notes?after={id}
     *
     * @since 0.22.0
     */
    public function __invoke(Request $request, HighlightsMarkdown $markdown, SyncSettings $settings): JsonResponse
    {
        abort_unless($settings->obsidian(), 404);

        $items = Item::query()->withoutBodies()->has('highlights')->with('highlights')
            ->where('items.id', '>', $request->integer('after'))->orderBy('items.id')->limit(self::PAGE)->get();
        $notes = [];

        foreach ($items as $item) {
            $handle = fopen('php://temp', 'w+');
            $markdown->writeItem($handle, $item);
            rewind($handle);
            $title = (string) preg_replace('/[\\\\\/:*?"<>|#^\[\]\x00-\x1f]+/u', ' ', Str::limit($item->displayTitle(), 80, ''));
            $title = trim(Str::squish($title), ' .');
            $notes[] = ['id' => $item->id, 'file' => ($title ?: 'Untitled')." (docket-{$item->id}).md", 'markdown' => stream_get_contents($handle)];
            fclose($handle);
        }

        return response()->json(['notes' => $notes, 'next' => $items->count() === self::PAGE ? $items->last()?->id : null]);
    }
}
