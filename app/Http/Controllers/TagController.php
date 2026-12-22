<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TagController extends Controller
{
    public function index(): View
    {
        return view('tags.index', [
            'tags' => Tag::query()->withCount('items')->orderBy('name')->get(),
        ]);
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

        $target = Tag::query()
            ->where('slug', Tag::slugFor($name))
            ->whereKeyNot($tag->id)
            ->first();

        if ($target === null) {
            $tag->update(['name' => $name, 'slug' => Tag::slugFor($name)]);

            return redirect()->route('tags.index')->with('status', "Renamed to \"{$name}\".");
        }

        DB::transaction(function () use ($tag, $target): void {
            $target->items()->syncWithoutDetaching($tag->items()->withTrashed()->pluck('items.id')->all());
            $tag->delete();
        });

        return redirect()->route('tags.index')->with('status', "Merged into \"{$target->name}\".");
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
