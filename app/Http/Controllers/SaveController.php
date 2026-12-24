<?php

namespace App\Http\Controllers;

use App\Enums\ItemSource;
use App\Exceptions\InvalidUrlException;
use App\Exceptions\UsageLimitReached;
use App\Models\Item;
use App\Services\ItemSaver;
use App\Services\UrlNormaliser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The bookmarklet and Android share target start as GET navigations. Each
 * validates the URL and shows a confirmation form; only its CSRF-protected
 * POST saves the link. If the session expired, auth returns to that page
 * after login.
 */
class SaveController extends Controller
{
    public function bookmarklet(Request $request, UrlNormaliser $normaliser): Response
    {
        try {
            $url = $normaliser->clean($request->string('url')->toString());
        } catch (InvalidUrlException $e) {
            return response()->view('save.done', ['result' => null, 'error' => $e->getMessage()], 422);
        }

        return response()->view('save.confirm', [
            'url' => $url,
            'title' => $request->string('title')->toString(),
            'action' => route('save.bookmarklet.store', [], false),
            'source' => __('Bookmarklet'),
        ]);
    }

    public function bookmarkletStore(Request $request, ItemSaver $saver): Response
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'title' => ['nullable', 'string', 'max:1000'],
            'note' => Item::noteRules(),
        ]);

        try {
            $result = $saver->save($data['url'], $data['title'] ?? null, null, ItemSource::Bookmarklet, $data['note'] ?? null);
        } catch (InvalidUrlException $e) {
            return response()->view('save.done', ['result' => null, 'error' => $e->getMessage()], 422);
        } catch (UsageLimitReached $e) {
            return response()->view('save.done', ['result' => null, 'error' => $e->getMessage()], $e->status, $e->retryAfter === null ? [] : ['Retry-After' => $e->retryAfter]);
        }

        return response()->view('save.done', ['result' => $result, 'error' => null]);
    }

    public function share(Request $request, UrlNormaliser $normaliser): Response|RedirectResponse
    {
        $url = $request->string('url')->toString();

        if ($url === '') {
            $url = $this->sharedUrl(
                $request->string('text')->toString(),
                $request->string('title')->toString(),
            );
        }

        if ($url === null) {
            return redirect()->route('items.index')->with('error', 'Nothing to save: the share did not include a link.');
        }

        try {
            $url = $normaliser->clean($url);
        } catch (InvalidUrlException $e) {
            return redirect()->route('items.index')->with('error', $e->getMessage());
        }

        return response()->view('save.confirm', [
            'url' => $url,
            'title' => $request->string('title')->toString(),
            'action' => route('save.share.store', [], false),
            'source' => __('Share sheet'),
        ]);
    }

    public function shareStore(Request $request, ItemSaver $saver): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'title' => ['nullable', 'string', 'max:1000'],
            'note' => Item::noteRules(),
        ]);

        try {
            $result = $saver->save($data['url'], $data['title'] ?? null, null, ItemSource::Share, $data['note'] ?? null);
        } catch (InvalidUrlException|UsageLimitReached $e) {
            return redirect()->route('items.index')->with('error', $e->getMessage());
        }

        return redirect()->route('items.index')->with('status', $result->message());
    }

    /**
     * Android apps disagree on where the link goes: some fill "url", most
     * put it in "text" (often after a headline), a few in "title".
     */
    protected function sharedUrl(string ...$fields): ?string
    {
        foreach ($fields as $field) {
            if (preg_match('#https?://[^\s<>"]+#i', $field, $match)) {
                return rtrim($match[0], '.,;:!?)\'"');
            }
        }

        return null;
    }
}
