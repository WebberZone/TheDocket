<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\PageCopies\PageCopies;
use App\Services\PageCopies\PageSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Viewing, making and removing the copy of an original page.
 *
 * @since 0.22.0
 */
class PageCopyController extends Controller
{
    /**
     * Someone else's page on Docket's own address: sandboxed, so it has an
     * origin of its own and can run nothing.
     *
     * @since 0.22.0
     */
    public function show(Item $item): Response
    {
        $contents = $item->page_copy_at === null ? null : Storage::disk(Item::disk())->get(PageCopies::path($item));
        $html = $contents === null ? false : gzdecode($contents);
        abort_if($html === false, 404);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => 'sandbox; '.PageSnapshot::POLICY."; form-action 'none'; base-uri 'none'; frame-ancestors 'none'",
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @since 0.22.0
     */
    public function store(Item $item, PageCopies $copies): RedirectResponse
    {
        abort_if($item->isEmailArticle(), 404);
        $copies->dispatch($item);

        return redirect()->route('items.show', $item)->with('status', 'Copying the page. Reload in a minute to see it.');
    }

    /**
     * @since 0.22.0
     */
    public function destroy(Item $item, PageCopies $copies): RedirectResponse
    {
        $copies->delete($item);

        return redirect()->route('items.show', $item)->with('status', 'The copy of the original page was deleted.');
    }
}
