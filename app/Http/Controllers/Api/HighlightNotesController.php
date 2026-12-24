<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Services\HighlightsMarkdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Highlights as one Markdown note per article, for the script that writes
 * them into an Obsidian vault.
 *
 * @since 0.22.0
 */
class HighlightNotesController extends Controller
{
    public const ABILITY = 'highlights:read';

    private const PAGE = 100;

    /**
     * GET /api/highlights/notes?after={id}
     *
     * @since 0.22.0
     */
    public function __invoke(Request $request, HighlightsMarkdown $markdown): JsonResponse
    {
        // The ability must be named: '*', which older tokens hold, is not enough.
        $token = $request->user()?->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken && in_array(self::ABILITY, $token->abilities ?? [], true), 403, 'This token may not read highlights or notes.');

        $items = Item::query()->withoutBodies()->annotated()->with('highlights')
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
