<?php

namespace App\Services;

use App\Enums\Feature;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Rule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tags and files links by the owner's rules. Rules only ever add.
 *
 * @since 0.22.0
 */
class Rules
{
    /**
     * @since 0.22.0
     *
     * @param  list<string>  $fields  which kinds of rule to run
     * @param  Collection<int, Rule>|null  $rules  already loaded, for bulk work
     */
    public function apply(Item $item, array $fields = Rule::FIELDS, ?Collection $rules = null): bool
    {
        $tags = [];
        $lists = [];

        foreach ($rules ?? Rule::query()->get() as $rule) {
            if (in_array($rule->field, $fields, true) && $rule->matches($item)) {
                if ($rule->tag !== null) {
                    $tags[] = $rule->tag;
                }

                if ($rule->reading_list_id !== null) {
                    $lists[] = $rule->reading_list_id;
                }
            }
        }

        if (($tags === [] && $lists === []) || ! app(Features::class)->enabled(Feature::Rules)) {
            return false;
        }

        $item->attachTagNames($tags);
        $item->readingLists()->syncWithoutDetaching($lists);

        return true;
    }

    /**
     * Delete lists, keeping what else their rules do. A rule left with
     * nothing to add goes too.
     *
     * @since 0.22.0
     *
     * @param  list<int>  $ids
     * @return array{lists: int, rules: int} lists deleted, and rules changed or deleted
     */
    public function deleteLists(array $ids): array
    {
        return DB::transaction(function () use ($ids): array {
            $rules = Rule::query()->whereIn('reading_list_id', $ids)->pluck('id');
            $lists = ReadingList::query()->whereIn('id', $ids)->delete();
            Rule::query()->whereIn('id', $rules)->whereNull('tag')->whereNull('reading_list_id')->delete();

            return ['lists' => $lists, 'rules' => $rules->count()];
        });
    }

    /**
     * Run one rule over everything already saved, the Trash excepted.
     *
     * @since 0.22.0
     *
     * @return int how many links matched
     */
    public function applyToExisting(Rule $rule): int
    {
        $rules = collect([$rule]);
        $matched = 0;

        Item::query()->withoutBodies()->chunkById(500, function ($items) use ($rules, &$matched): void {
            foreach ($items as $item) {
                $matched += $this->apply($item, Rule::FIELDS, $rules) ? 1 : 0;
            }
        }, 'items.id', 'id');

        return $matched;
    }
}
