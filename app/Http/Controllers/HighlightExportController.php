<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\HighlightsMarkdown;
use App\Support\DisplayDate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Markdown downloads of highlights and notes.
 *
 * @since 0.22.0
 */
class HighlightExportController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function item(Item $item, HighlightsMarkdown $markdown): StreamedResponse
    {
        $item->load('highlights');
        abort_if($item->highlights->isEmpty() && $item->currentNote() === null, 404);

        $name = Str::limit(Str::slug($item->displayTitle()), 80, '') ?: 'article-'.$item->id;

        return $this->download($name.'.md', fn ($handle) => $markdown->writeItem($handle, $item));
    }

    /**
     * @since 0.22.0
     */
    public function all(HighlightsMarkdown $markdown): StreamedResponse
    {
        return $this->download('docket-highlights-'.DisplayDate::local()->format('Y-m-d').'.md', fn ($handle) => $markdown->writeAll($handle));
    }

    /**
     * @param  callable(resource): void  $write
     */
    private function download(string $name, callable $write): StreamedResponse
    {
        return response()->streamDownload(function () use ($write): void {
            $handle = fopen('php://output', 'w');

            if ($handle !== false) {
                $write($handle);
                fclose($handle);
            }
        }, $name, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }
}
