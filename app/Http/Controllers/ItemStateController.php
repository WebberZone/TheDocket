<?php

namespace App\Http\Controllers;

use App\Enums\FetchStatus;
use App\Models\Item;
use App\Services\FetchDispatcher;
use App\Services\ScreenshotDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The one-tap actions on an item. Each answers JSON to fetch() calls from
 * the reader and redirects for plain form posts.
 */
class ItemStateController extends Controller
{
    public function archive(Request $request, Item $item): JsonResponse|RedirectResponse
    {
        // Nothing to undo if it was archived already.
        $undo = $item->isArchived() ? [] : [$item->id];
        $item->archive();

        // Archiving from the reader means "done with this one": go back to
        // the list rather than staying on the article.
        $response = $request->input('then') === 'list' && ! $request->expectsJson()
            ? redirect()->route('items.index')->with('status', 'Archived.')
            : $this->respond($request, $item, 'Archived.');

        if ($undo !== [] && $response instanceof RedirectResponse) {
            $response->with('undo_archive', $undo);
        }

        return $response;
    }

    public function unarchive(Request $request, Item $item): JsonResponse|RedirectResponse
    {
        $item->unarchive();

        return $this->respond($request, $item, 'Moved back to Inbox.');
    }

    public function favourite(Request $request, Item $item): JsonResponse|RedirectResponse
    {
        $item->setFavourite(true);

        return $this->respond($request, $item, 'Added to favorites.');
    }

    public function unfavourite(Request $request, Item $item): JsonResponse|RedirectResponse
    {
        $item->setFavourite(false);

        return $this->respond($request, $item, 'Removed from favorites.');
    }

    public function keepLink(Request $request, Item $item): JsonResponse|RedirectResponse
    {
        abort_unless($item->fetch_status === FetchStatus::Failed && ! $item->hasArticle(), 409);

        $item->forceFill([
            'fetch_status' => FetchStatus::NoArticle,
            'fetch_error' => null,
        ])->save();

        return $this->respond($request, $item, 'Link kept. You can fetch the article later from the reader.');
    }

    public function retry(Request $request, Item $item): JsonResponse|RedirectResponse
    {
        $item->forceFill([
            'fetch_status' => FetchStatus::Pending,
            'fetch_error' => null,
            'fetch_attempts' => 0,
        ])->save();

        app(FetchDispatcher::class)->dispatch($item);

        $item->refresh();

        return $this->respond($request, $item, match ($item->fetch_status) {
            FetchStatus::Failed => 'The article still could not be fetched.',
            FetchStatus::Fetched => 'Article fetched.',
            default => $item->hasArticle()
                ? 'Refresh started. Your saved copy remains available. Check back in about a minute; some sites take longer.'
                : __('Your link is saved. :app is trying to fetch the article again.'),
        });
    }

    public function screenshot(Request $request, Item $item, ScreenshotDispatcher $screenshots): JsonResponse|RedirectResponse
    {
        $result = $screenshots->dispatch($item);
        $message = match ($result) {
            'queued' => 'Screenshot capture queued. Reload this page later to check for it.',
            'no-page' => 'There is no web page to capture for this item.',
            'cooldown' => 'A screenshot was requested recently. Try again in a few minutes.',
            'failed' => __(':app could not start the screenshot capture. Your current preview is unchanged.'),
            default => config('docket.hosted')
                ? 'Screenshot previews are not available right now.'
                : 'Add your Cloudflare details under Settings, Screenshots first.',
        };

        $item->refresh();

        return $this->respond($request, $item, $message);
    }

    /**
     * Reader scroll position, sent while reading and on leaving the page. A
     * page that was fetched ahead sends no position, only that it was opened.
     */
    public function progress(Request $request, Item $item): Response
    {
        $data = $request->validate([
            'progress' => ['sometimes', 'required', 'numeric', 'min:0', 'max:1'],
        ]);

        if (isset($data['progress'])) {
            $item->read_progress = round((float) $data['progress'], 4);
        }

        $item->forceFill(['last_read_at' => now()])->saveQuietly();

        return response()->noContent();
    }

    protected function respond(Request $request, Item $item, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'status' => $item->status->value,
                'is_favourite' => $item->is_favourite,
                'fetch_status' => $item->fetch_status->value,
                'screenshot_status' => $item->screenshot_status,
            ]);
        }

        return back()->with('status', $message);
    }
}
