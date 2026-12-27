<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Models\Highlight;
use App\Models\Item;
use App\Services\Features;
use App\Services\ImageLocaliser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The list the service worker (public/sw.js) keeps on the device for
 * offline reading: the newest unread articles that have a readable copy,
 * each with the reader page's address, a version that changes whenever the
 * page would, and the stored images the page uses.
 *
 * The worker fetches each reader page and image itself, so this only says
 * what to keep. Anything not in the list is dropped from the device on the
 * next sync, which is how archiving or deleting an article (or turning the
 * setting down to 0) removes its offline copy.
 */
class OfflineController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $limit = (int) settings('offline.articles');

        $notes = app(Features::class)->enabled(Feature::Notes);
        $items = $limit < 1 ? [] : DB::transaction(fn (): array => $this->manifest($limit, $notes));

        return response()->json(
            ['items' => $items],
            200,
            ['Cache-Control' => 'no-store']
        );
    }

    /** @return list<array{url: string, fetch_url: string, version: string, title: string, site: string, minutes: int, images: list<string>}> */
    private function manifest(int $limit, bool $notes): array
    {
        $items = Item::query()
            ->withoutBodies()
            ->addSelect(['items.ai_summary', 'items.ai_tags'])
            ->unread()
            ->whereNotNull('items.content_html')
            ->where('items.content_html', '!=', '')
            ->sorted('newest')
            ->with(['tags', 'highlights'])
            ->limit($limit)
            ->get()
            ->keyBy('id');

        if ($items->isEmpty()) {
            return [];
        }

        // Stream the large HTML column within the same SQLite snapshot as the metadata.
        $bodies = Item::query()->whereKey($items->modelKeys())
            ->toBase()->select(['items.id', 'items.content_html'])->cursor();

        $manifest = array_fill_keys($items->modelKeys(), []);
        foreach ($bodies as $body) {
            $item = $items[$body->id];
            $html = (string) $body->content_html;
            $manifest[$body->id] = [
                'url' => route('items.show', $item, false),
                'fetch_url' => route('items.offline', $item, false),
                'version' => $this->version($item, $html, $notes),
                'title' => $item->displayTitle(),
                'site' => $item->site_name ?: $item->host(),
                'minutes' => (int) $item->reading_time,
                'images' => $this->images($item, $html),
            ];
        }

        return array_values($manifest);
    }

    protected function version(Item $item, string $html, bool $notes): string
    {
        return hash('sha256', serialize([
            $item->title,
            $notes ? $item->note : null,
            $item->author,
            $item->site_name,
            $item->excerpt,
            $item->published_at?->format('U.u'),
            $item->reading_time,
            $item->status->value,
            $item->fetch_status->value,
            $item->fetch_error,
            $item->remind_on?->toDateString(),
            $item->link_broken_at?->format('U.u'),
            $item->link_error,
            $item->ai_summary,
            $item->ai_tags,
            $item->fetched_at?->format('U.u'),
            $item->screenshot_path,
            $item->screenshot_status,
            $item->screenshot_at?->format('U.u'),
            $html,
            $item->tags->pluck('name')->all(),
            $item->highlights->map(fn (Highlight $highlight): array => [$highlight->id, $highlight->note])->all(),
        ]));
    }

    /**
     * The stored images the article's HTML points at. Remote images are
     * left out: they come from other sites and can't be kept reliably.
     *
     * @return list<string>
     */
    protected function images(Item $item, string $html): array
    {
        // The route's own prefix, so this follows any change to the URL.
        $template = route('items.image', ['item' => $item, 'filename' => 'x'], false);
        $prefix = substr($template, 0, -strlen('x/view'));

        preg_match_all(
            '#src="('.preg_quote($prefix, '#').ImageLocaliser::FILENAME_PATTERN.'/view)"#',
            $html,
            $matches
        );

        $images = $matches[1];
        if ($item->screenshot_path) {
            $images[] = route('items.image', ['item' => $item, 'filename' => $item->screenshot_path], false);
        }

        return array_values(array_unique($images));
    }
}
