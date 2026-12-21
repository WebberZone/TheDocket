<?php

namespace App\Http\Controllers;

use App\Models\ReadingList;
use App\Models\Rule;
use App\Models\Tag;
use App\Services\Rules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Rules that tag or file links.
 *
 * @since 0.22.0
 */
class RuleController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function index(): View
    {
        return view('rules.index', [
            'rules' => Rule::query()->with('readingList')->orderBy('id')->get(),
            'lists' => ReadingList::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * @since 0.22.0
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'field' => ['required', 'in:'.implode(',', Rule::FIELDS)],
            'value' => ['required', 'string', 'max:200'],
            'tag' => ['nullable', 'string', 'max:100'],
            'reading_list_id' => ['nullable', 'integer', 'exists:reading_lists,id'],
        ]);

        $tag = Tag::cleanName((string) ($data['tag'] ?? '')) ?: null;
        $list = $data['reading_list_id'] ?? null;

        if ($tag === null && $list === null) {
            throw ValidationException::withMessages(['tag' => 'Give a tag, a list or both.']);
        }

        $value = trim($data['value']);

        if ($data['field'] === Rule::DOMAIN) {
            // Accept a pasted address as well as a bare domain.
            $host = (string) parse_url(str_contains($value, '://') ? $value : "https://{$value}", PHP_URL_HOST);
            $value = (string) preg_replace('/^www\./', '', mb_strtolower($host));
        }

        if ($value === '') {
            throw ValidationException::withMessages(['value' => 'Give something to match.']);
        }

        if (Rule::query()->count() >= Rule::MAX) {
            throw ValidationException::withMessages(['value' => 'You have as many rules as Docket allows. Delete one first.']);
        }

        Rule::query()->create(['field' => $data['field'], 'value' => $value, 'tag' => $tag, 'reading_list_id' => $list]);

        return redirect()->route('rules.index')->with('status', 'Rule added. It applies to links saved from now on.');
    }

    /**
     * @since 0.22.0
     */
    public function apply(Rule $rule, Rules $rules): RedirectResponse
    {
        $matched = $rules->applyToExisting($rule);

        return redirect()->route('rules.index')->with('status', "Applied to {$matched} saved ".($matched === 1 ? 'link.' : 'links.'));
    }

    /**
     * @since 0.22.0
     */
    public function destroy(Rule $rule): RedirectResponse
    {
        $rule->delete();

        return redirect()->route('rules.index')->with('status', 'Rule deleted. Tags and lists it added stay.');
    }
}
