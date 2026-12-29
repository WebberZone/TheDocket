<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TagController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->string('q')->limit(Tag::MAX_LENGTH, ''));

        $sort = in_array($request->query('sort'), ['most', 'unused'], true) ? $request->query('sort') : 'name';
        $tags = Tag::query()->when($q !== '', fn (Builder $tags) => $tags->named($q))->withItemsCount()->orderBy('name')->get();

        return view('tags.index', [
            'q' => $q,
            'sort' => $sort,
            'tags' => match ($sort) {
                'most' => $tags->sortByDesc('items_count')->values(),
                'unused' => $tags->where('items_count', 0)->values(),
                default => $tags,
            },
        ]);
    }

    /**
     * Tag names for the tag picker: those matching the query, most used first.
     *
     * @since 0.23.0
     */
    public function suggest(Request $request): JsonResponse
    {
        $query = trim((string) $request->string('q')->limit(100, ''));

        return response()->json(
            Tag::query()
                ->when($query !== '', fn (Builder $tags) => $tags->named($query))
                ->withItemsCount()
                ->orderByDesc('items_count')
                ->orderBy('name')
                ->limit(20)
                ->pluck('name')
                ->map(fn (string $name): array => ['name' => $name])
        );
    }

    /**
     * Create one or more tags from a comma-separated list.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'names' => ['required', 'string', 'max:1000'],
        ]);

        $names = Tag::parseList($data['names']);

        if ($names === []) {
            return back()->withErrors(['names' => 'Enter a tag name.']);
        }

        $before = Tag::query()->count();
        Tag::idsForNames($names);
        $added = Tag::query()->count() - $before;

        $status = $added === 0
            ? 'Those tags already exist.'
            : trans_choice('Added :count tag.|Added :count tags.', $added);

        return redirect()->route('tags.index')->with('status', $status);
    }

    /**
     * Delete the selected tags. The items keep everything else.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $count = Tag::query()->whereIn('id', $data['ids'])->delete();

        return redirect()->route('tags.index')->with('status', trans_choice('Deleted :count tag.|Deleted :count tags.', $count));
    }

    /**
     * Rename a tag. Renaming onto another tag's name merges the two.
     */
    public function update(Request $request, Tag $tag): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:'.Tag::MAX_LENGTH],
        ]);

        $name = Tag::cleanName($data['name']);

        if ($name === '') {
            return back()->withErrors(['name' => 'Enter a tag name.']);
        }

        $filter = array_filter(['q' => (string) $request->string('q'), 'sort' => (string) $request->string('sort')]);

        $target = Tag::query()
            ->where('slug', Tag::slugFor($name))
            ->whereKeyNot($tag->id)
            ->first();

        if ($target === null) {
            $tag->update(['name' => $name, 'slug' => Tag::slugFor($name)]);

            return redirect()->route('tags.index', $filter)->with('status', "Renamed to \"{$name}\".");
        }

        if (! $request->boolean('merge')) {
            return redirect()->route('tags.index', $filter)->with('merge', [
                'id' => $tag->id,
                'from' => $tag->name,
                'into' => $target->name,
                'count' => $tag->items()->withTrashed()->count(),
            ]);
        }

        DB::transaction(function () use ($tag, $target): void {
            $target->items()->syncWithoutDetaching($tag->items()->withTrashed()->pluck('items.id')->all());
            $tag->delete();
        });

        return redirect()->route('tags.index', $filter)->with('status', "Merged into \"{$target->name}\".");
    }

    /**
     * Delete a tag. The items keep everything else.
     */
    public function destroy(Tag $tag): RedirectResponse
    {
        $tag->delete();

        return redirect()->route('tags.index')->with('status', "Deleted the tag \"{$tag->name}\".");
    }
}
