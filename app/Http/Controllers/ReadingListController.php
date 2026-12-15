<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ReadingList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
     * Delete the selected lists. Their saved links are kept.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $count = 0;
        DB::transaction(function () use ($data, &$count): void {
            $count = ReadingList::query()->whereIn('id', $data['ids'])->delete();
        });

        return redirect()->route('lists.index')->with('status', trans_choice('Deleted :count list. Your saved links were kept.|Deleted :count lists. Your saved links were kept.', $count));
    }

    public function show(Request $request, ReadingList $list): View
    {
        $q = trim($request->string('q')->toString());
        $sort = $request->query('sort');
        $sort = is_string($sort) && array_key_exists($sort, Item::SORTS) ? $sort : null;
        $query = $list->items()->withoutBodies()->with('tags');

        if ($q !== '') {
            $query->search($q, $sort === null);
        }

        if ($q === '' || $sort !== null) {
            $query->sorted($sort);
        }

        return view('items.index', [
            'items' => $query->paginate(max(1, (int) settings('per_page')))->withQueryString(),
            'view' => 'list',
            'list' => $list,
            'lists' => ReadingList::query()->orderBy('name')->get(),
            'q' => $q,
            'sort' => $sort ?? ($q !== '' ? 'relevance' : 'newest'),
            'heading' => $list->name,
            'description' => 'Links saved to this list. A link can belong to more than one list.',
        ]);
    }

    public function destroy(ReadingList $list): RedirectResponse
    {
        DB::transaction(fn () => $list->delete());

        return redirect()->route('lists.index')->with('status', 'List deleted. Your saved links were kept.');
    }
}
