<?php

namespace App\Http\Controllers;

use App\Enums\ItemSource;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\SavedView;
use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SavedViewController extends Controller
{
    private const SORTS = Item::SORTS + ['relevance' => 'Most relevant'];

    public function index(): View
    {
        return $this->form(null);
    }

    public function show(Request $request, SavedView $savedView): View|RedirectResponse
    {
        $query = Item::query()->withoutBodies()->with('tags');
        $filters = array_merge([
            'state' => 'inbox',
            'max_reading_time' => null,
            'tag_ids' => [],
            'source' => null,
            'list_id' => null,
            'q' => '',
        ], $savedView->filters ?? []);

        if ($filters['state'] === 'inbox') {
            $query->unread();
        } elseif ($filters['state'] === 'archive') {
            $query->archived();
        } elseif ($filters['state'] === 'favourites') {
            $query->favourites();
        }

        if ($filters['max_reading_time'] !== null) {
            $query->where('reading_time', '>', 0)->where('reading_time', '<=', $filters['max_reading_time']);
        }

        if ($filters['tag_ids'] !== []) {
            $query->whereHas('tags', fn ($tags) => $tags->whereIn('tags.id', $filters['tag_ids']));
        }

        if ($filters['source'] !== null) {
            $query->where('source', $filters['source']);
        }

        if ($filters['list_id'] !== null) {
            $query->whereHas('readingLists', fn ($lists) => $lists->where('reading_lists.id', $filters['list_id']));
        }

        $requestedQuery = trim($request->string('q')->toString());
        $q = trim($filters['q'].' '.$requestedQuery);
        $sort = $request->query('sort');
        $sort = $request->has('sort') && blank($sort) ? 'relevance' : $sort;
        $sort = is_string($sort) && array_key_exists($sort, self::SORTS) ? $sort : $savedView->sort;

        if ($q !== '') {
            $query->search($q, $sort === 'relevance');
        }

        if ($sort !== 'relevance' || $q === '') {
            $query->sorted($sort === 'relevance' ? 'newest' : $sort);
        }

        $items = $query->paginate(max(1, (int) settings('per_page')))->withQueryString();

        if ($items->currentPage() > $items->lastPage()) {
            return redirect()->to($items->url($items->lastPage()));
        }

        return view('items.index', [
            'items' => $items,
            'allIds' => $items->hasPages() ? Item::selectableIds($query) : [],
            'view' => 'saved',
            'tag' => null,
            'list' => null,
            'lists' => ReadingList::query()->orderBy('name')->get(),
            'sort' => $sort,
            'q' => $q,
            'searchInput' => $requestedQuery,
            'heading' => $savedView->name,
            'description' => match (true) {
                $filters['list_id'] !== null && ! ReadingList::whereKey($filters['list_id'])->exists() => 'The selected list has been deleted. Edit this view to choose another.',
                $filters['tag_ids'] !== [] && ! Tag::whereKey($filters['tag_ids'])->exists() => 'The selected tags have been deleted. Edit this view to choose new tags.',
                default => 'A saved view that updates as your library changes.',
            },
            'savedView' => $savedView,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $savedView = SavedView::query()->create($data);

        return redirect()->route('saved-views.show', $savedView)->with('status', 'View saved.');
    }

    public function edit(SavedView $savedView): View
    {
        return $this->form($savedView);
    }

    private function form(?SavedView $savedView): View
    {
        return view('saved-views.index', [
            'filters' => $savedView->filters ?? $this->prefill(),
            'lists' => ReadingList::query()->orderBy('name')->get(['id', 'name']),
            'sort' => $savedView->sort ?? (array_key_exists(request()->string('sort')->toString(), self::SORTS) ? request()->string('sort')->toString() : 'newest'),
            'views' => SavedView::query()->orderBy('name')->get(['id', 'name']),
            'tags' => Tag::query()->orderBy('name')->get(),
            'sources' => ItemSource::cases(),
            'sorts' => self::SORTS,
            'editing' => $savedView,
        ]);
    }

    /**
     * The filters a "Save this view" link carried, to fill in the form.
     *
     * @since 0.23.0
     *
     * @return array<string, mixed>
     */
    private function prefill(): array
    {
        $request = request();
        $text = fn (string $key): ?string => is_string($request->query($key)) ? $request->query($key) : null;

        return array_filter([
            'q' => $text('q'),
            'state' => $text('state'),
            'source' => $text('source'),
            'max_reading_time' => $text('max_reading_time'),
            'list_id' => (int) $text('list_id'),
            'tag_ids' => array_map('intval', array_filter((array) $request->query('tag_ids', []), 'is_scalar')),
        ]);
    }

    public function update(Request $request, SavedView $savedView): RedirectResponse
    {
        $savedView->update($this->validated($request, $savedView));

        return redirect()->route('saved-views.show', $savedView)->with('status', 'View updated.');
    }

    public function destroy(SavedView $savedView): RedirectResponse
    {
        $savedView->delete();

        return redirect()->route('saved-views.index')->with('status', 'View deleted.');
    }

    private function validated(Request $request, ?SavedView $savedView = null): array
    {
        $uniqueName = Rule::unique('saved_views', 'name');

        if ($savedView !== null) {
            $uniqueName->ignore($savedView);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', $uniqueName],
            'state' => ['required', 'in:inbox,archive,favourites,all'],
            'list_id' => ['nullable', 'integer', 'exists:reading_lists,id'],
            'max_reading_time' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'q' => ['nullable', 'string', 'max:200'],
            'tag_ids' => ['nullable', 'array', 'max:50'],
            'tag_ids.*' => ['integer', 'distinct', 'exists:tags,id'],
            'source' => ['nullable', 'in:'.implode(',', array_map(fn (ItemSource $source) => $source->value, ItemSource::cases()))],
            'sort' => ['required', 'in:'.implode(',', array_keys(self::SORTS))],
        ]);

        return [
            'name' => trim($data['name']),
            'filters' => [
                'state' => $data['state'],
                'max_reading_time' => isset($data['max_reading_time']) ? (int) $data['max_reading_time'] : null,
                'tag_ids' => array_map('intval', $data['tag_ids'] ?? []),
                'source' => $data['source'] ?? null,
                'list_id' => isset($data['list_id']) ? (int) $data['list_id'] : null,
                'q' => trim($data['q'] ?? ''),
            ],
            'sort' => $data['sort'],
        ];
    }
}
