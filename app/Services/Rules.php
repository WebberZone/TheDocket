<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Rule;
use Illuminate\Support\Collection;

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

        $item->attachTagNames($tags);
        $item->readingLists()->syncWithoutDetaching($lists);

        return $tags !== [] || $lists !== [];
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
