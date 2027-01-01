<?php

namespace App\Http\Controllers;

use App\Enums\ItemSource;
use App\Exceptions\InvalidUrlException;
use App\Exceptions\UsageLimitReached;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Services\ImageLocaliser;
use App\Services\ItemSaver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ItemController extends Controller
{
    /**
     * Titles for each list view, keyed by the route's "view" default.
     */
    public const VIEWS = [
        'unread' => 'Inbox',
        'archive' => 'Archive',
        'favourites' => 'Favorites',
        'search' => 'Search',
        'tag' => 'Tagged',
    ];

    /**
     * Every list: unread (the home page), archive, favorites, a tag, or
     * search results. ?sort= picks newest/oldest/longest; search results
     * default to relevance.
     */
    public function index(Request $request, string $view = 'unread'): View|RedirectResponse
    {
        return $this->list($request, $view);
    }

    /**
     * One tag's items. A separate action because route defaults and bound
     * parameters reach the controller positionally, so one signature can't
     * serve both.
     */
    public function tagged(Request $request, Tag $tag): View|RedirectResponse
    {
        return $this->list($request, 'tag', $tag);
    }

    protected function list(Request $request, string $view, ?Tag $tag = null): View|RedirectResponse
    {
        $view = array_key_exists($view, self::VIEWS) ? $view : 'unread';
        $q = trim($request->string('q')->toString());
        $sort = $request->query('sort');
        $sort = is_string($sort) && array_key_exists($sort, Item::SORTS) ? $sort : null;
        $fetch = $request->query('fetch');
        $fetch = in_array($fetch, ['pending', 'failed'], true) ? $fetch : null;

        $query = Item::query()->withoutBodies()->with('tags');

        if ($view === 'archive') {
            $query->archived();
        } elseif ($view === 'favourites') {
            $query->favourites();
        } elseif ($view === 'tag' && $tag !== null) {
            $query->tagged($tag);
        } elseif ($view !== 'search' && $fetch === null) {
            $query->unread();
        }

        if ($fetch !== null) {
            $query->where('fetch_status', $fetch);
        }

        $unsearched = clone $query;
        $this->searched($query, $q, $q, $sort);
        $items = $query->paginate(max(1, (int) settings('per_page')))->withQueryString();
        $corrected = $q !== '' && $items->total() === 0 ? Item::correctSearch($q) : null;

        if ($corrected !== null) {
            $query = $this->searched($unsearched, $q, $corrected, $sort);
            $items = $query->paginate(max(1, (int) settings('per_page')))->withQueryString();
        }

        if ($items->currentPage() > $items->lastPage()) {
            return redirect()->to($items->url($items->lastPage()));
        }

        return view('items.index', [
            'items' => $items,
            'view' => $view,
            'tag' => $tag,
            'list' => null,
            'lists' => ReadingList::query()->orderBy('name')->get(),
            'q' => $q,
            'snippets' => $q !== '' ? Item::searchSnippets($corrected ?? $q, $items->pluck('id')->all()) : [],
            'corrected' => $items->total() > 0 ? $corrected : null,
            'allIds' => $items->hasPages() ? Item::selectableIds($query) : [],
            'sort' => $sort ?? ($q !== '' ? 'relevance' : 'newest'),
            'fetch' => $fetch,
            'heading' => match (true) {
                $fetch === 'failed' => 'Fetch errors',
                $fetch === 'pending' => 'Waiting to fetch',
                $view === 'tag' && $tag !== null => $tag->name,
                default => self::VIEWS[$view],
            },
            'description' => match ($fetch ?? $view) {
                'failed' => 'Links whose article could not be fetched.',
                'pending' => 'Links still waiting to be fetched.',
                'unread' => 'Links you save appear here and stay until you archive them. Reading a link does not remove it from your Inbox.',
                'archive' => 'Links you have finished with or moved out of your Inbox. You can move any link back to the Inbox.',
                'favourites' => 'Links you have marked as favorites. Favorites can be in your Inbox or Archive.',
                'search' => 'Search saved links, tags, your notes and the text of fetched articles. Add #tag to see only links with that tag, or -#tag to leave them out.',
                default => 'Links carrying this tag. A link can have several tags.',
            },
        ]);
    }

    /**
     * Apply the search and the order to a list's query.
     *
     * @since 0.32.0
     *
     * @param  Builder<Item>  $query
     * @return Builder<Item>
     */
    private function searched(Builder $query, string $q, string $term, ?string $sort): Builder
    {
        if ($q !== '') {
            $query->search($term, $sort === null);
        }

        if ($q === '' || $sort !== null) {
            $query->sorted($sort);
        }

        return $query;
    }

    /**
     * Save a pasted link.
     */
    public function store(Request $request, ItemSaver $saver): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'url' => ['required', 'string', 'max:2048'],
            'title' => ['nullable', 'string', 'max:1000'],
            'tags' => ['nullable', 'string', 'max:1000'],
            'list_id' => ['nullable', 'integer', 'exists:reading_lists,id'],
            'return_to' => ['nullable', 'string', 'max:4096'],
            'note' => Item::noteRules(),
        ]);

        if ($validator->fails()) {
            return $this->saveRedirect($request)->withErrors($validator)->withInput();
        }

        $data = $validator->validated();

        try {
            $result = $saver->save($data['url'], $data['title'] ?? null, $data['tags'] ?? null, ItemSource::Web, $data['note'] ?? null);
            if (filled($data['list_id'] ?? null)) {
                $result->item->readingLists()->syncWithoutDetaching([(int) $data['list_id']]);
            }
        } catch (InvalidUrlException|UsageLimitReached $e) {
            return $this->saveRedirect($request)->withErrors(['url' => $e->getMessage()])->withInput();
        } catch (ValidationException $e) {
            return $this->saveRedirect($request)->withErrors($e->errors())->withInput();
        }

        return $this->saveRedirect($request)->with('status', $result->message())->with('saved_item', $result->item->id);
    }

    protected function saveRedirect(Request $request): RedirectResponse
    {
        if (! $request->exists('return_to')) {
            return back();
        }

        $path = $request->input('return_to');

        if (! is_string($path) || ! str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\') || preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return redirect()->route('items.index');
        }

        $parts = parse_url($path);

        if ($parts === false || array_intersect(['scheme', 'host', 'user', 'pass'], array_keys($parts)) !== [] || ! str_starts_with((string) ($parts['path'] ?? ''), '/')) {
            return redirect()->route('items.index');
        }

        return redirect()->to($path);
    }

    /**
     * The reader.
     */
    public function show(Request $request, Item $item, ImageLocaliser $images): View
    {
        $item->load(['tags', 'readingLists', 'highlights']);
        $images->fillSizes($item);
        $prefetched = $request->prefetch();

        // Fetched ahead of a click: not read yet, and any message waits for a page that is seen.
        if ($prefetched) {
            $request->session()->reflash();
        } else {
            $item->forceFill(['last_read_at' => now()])->saveQuietly();
        }

        return view('items.show', [
            'item' => $item,
            'prefetched' => $prefetched,
            'lists' => ReadingList::query()->orderBy('name')->get(),
            'hasImages' => DB::table('media_images')->where('item_id', $item->id)->exists(),
        ]);
    }

    public function offline(Item $item, ImageLocaliser $images): View
    {
        $item->load(['tags', 'readingLists', 'highlights']);
        $images->fillSizes($item);

        return view('items.show', [
            'item' => $item,
            'lists' => ReadingList::query()->orderBy('name')->get(),
        ]);
    }

    /**
     * Edit the title and tags.
     */
    public function update(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:1000'],
            'tags' => ['nullable', 'string', 'max:1000'],
            'lists' => ['nullable', 'array'],
            'lists.*' => ['integer', 'exists:reading_lists,id'],
            'lists_submitted' => ['sometimes', 'boolean'],
        ]);

        $title = trim((string) ($data['title'] ?? ''));
        $keptTitle = $request->has('title') && $title === '' && trim((string) $item->title) !== '';

        if ($title !== '') {
            $item->title = $title;
            $item->save();
        }

        if ($request->has('tags')) {
            $item->syncTagNames(Tag::parseList($data['tags'] ?? null));
        }

        if ($request->boolean('lists_submitted')) {
            $item->readingLists()->sync($data['lists'] ?? []);
        }

        return back()->with('status', $keptTitle ? 'Saved your changes. A title cannot be empty, so the old one was kept.' : 'Saved your changes.');
    }

    /**
     * Replace the note; saving it empty clears it. Errors have a bag of their
     * own, as the quick-add dialog is on the same page.
     *
     * @since 0.23.0
     */
    public function updateNote(Request $request, Item $item): RedirectResponse
    {
        // Not back(): the reader sends no referrer.
        $reader = redirect()->to(route('items.show', $item).'#note');
        $validator = Validator::make($request->all(), ['note' => Item::noteRules()]);

        if ($validator->fails()) {
            return $reader->withErrors($validator, 'note')->withInput();
        }

        $note = Item::cleanNote($validator->validated()['note'] ?? null);

        // Another tab, a phone or the add-on may have added to the note since.
        if ($note !== $item->note && $request->input('opened_on') !== $item->noteHash()) {
            return $reader->withErrors(['note' => __('This note has changed since you opened the page. Save again to replace it with your text.')], 'note')->withInput();
        }

        $item->forceFill(['note' => $note])->save();

        return $reader->with('status', 'Saved your note.');
    }

    public function destroy(Request $request, Item $item): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            $item->delete();

            return response()->json(['message' => 'Moved to Trash.']);
        }

        $fromReader = url()->previous() === route('items.show', $item);

        $item->delete();

        return ($fromReader ? redirect()->route('items.index') : back())
            ->with('status', 'Moved to Trash.')
            ->with('undo', [$item->id]);
    }
}
