<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ReadingList;
use App\Services\Rules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReadingListController extends Controller
{
    public function index(): View
    {
        return view('lists.index', [
            'lists' => ReadingList::query()->withCount('items')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['name' => trim($request->string('name')->toString())]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:reading_lists,name'],
            'item_id' => ['nullable', 'integer', 'exists:items,id'],
            'stay' => ['nullable', 'boolean'],
        ]);

        $list = ReadingList::query()->create(['name' => trim($data['name'])]);

        if (filled($data['item_id'] ?? null)) {
            $item = Item::query()->findOrFail($data['item_id']);
            $item->readingLists()->attach($list);

            return redirect()->route('items.show', $item)->with('status', 'List created and added to this link.');
        }

        if ($request->boolean('stay')) {
            return redirect()->route('lists.index')->with('status', "Created the list \"{$list->name}\".");
        }

        return redirect()->route('lists.show', $list)->with('status', 'List created.');
    }

    /**
     * @since 0.28.0
     */
    public function update(Request $request, ReadingList $list): RedirectResponse
    {
        $request->merge(['name' => trim($request->string('name')->toString())]);
        $data = $request->validateWithBag('rename', [
            'name' => ['required', 'string', 'max:100', Rule::unique('reading_lists', 'name')->ignore($list)],
        ]);

        $list->update(['name' => $data['name']]);

        return redirect()->route('lists.index')->with('status', "Renamed to \"{$list->name}\".");
    }

    /**
     * Delete the selected lists. Their saved links are kept.
     */
    public function bulkDestroy(Request $request, Rules $rules): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $deleted = $rules->deleteLists(array_values(array_map(intval(...), $data['ids'])));

        return redirect()->route('lists.index')->with('status', trans_choice('Deleted :count list. Your saved links were kept.|Deleted :count lists. Your saved links were kept.', $deleted['lists']).$this->ruleNote($deleted));
    }

    public function show(Request $request, ReadingList $list): View|RedirectResponse
    {
        $q = trim($request->string('q')->toString());
        $sort = $request->query('sort');
        $sort = is_string($sort) && array_key_exists($sort, Item::SORTS) ? $sort : null;
        // Not $list->items(): paginating the relation would select items.*, bodies included.
        $query = Item::query()->withoutBodies()->with('tags')
            ->whereHas('readingLists', fn ($lists) => $lists->whereKey($list->id));

        if ($q !== '') {
            $query->search($q, $sort === null);
        }

        if ($q === '' || $sort !== null) {
            $query->sorted($sort);
        }

        $items = $query->paginate(max(1, (int) settings('per_page')))->withQueryString();

        if ($items->currentPage() > $items->lastPage()) {
            return redirect()->to($items->url($items->lastPage()));
        }

        return view('items.index', [
            'items' => $items,
            'allIds' => $items->hasPages() ? Item::selectableIds($query) : [],
            'view' => 'list',
            'list' => $list,
            'lists' => ReadingList::query()->orderBy('name')->get(),
            'q' => $q,
            'sort' => $sort ?? ($q !== '' ? 'relevance' : 'newest'),
            'heading' => $list->name,
            'description' => 'Links saved to this list. A link can belong to more than one list.',
        ]);
    }

    public function destroy(ReadingList $list, Rules $rules): RedirectResponse
    {
        $deleted = $rules->deleteLists([$list->id]);

        return redirect()->route('lists.index')->with('status', 'List deleted. Your saved links were kept.'.$this->ruleNote($deleted));
    }

    /**
     * @since 0.22.0
     *
     * @param  array{lists: int, rules: int}  $deleted
     */
    private function ruleNote(array $deleted): string
    {
        return $deleted['rules'] === 0 ? '' : ' '.trans_choice(':count rule that filed into :lists was changed or removed.|:count rules that filed into :lists were changed or removed.', $deleted['rules'], [
            'lists' => trans_choice('the deleted list|the deleted lists', $deleted['lists']),
        ]);
    }
}
