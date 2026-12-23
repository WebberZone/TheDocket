<?php

namespace App\Services;

use App\Models\Rule;

/**
 * How many rules may be kept: the stricter of docket.rules.max and the plan's
 * limit. Null means any number. For the server's setting 0 means no limit,
 * for a plan it means none.
 *
 * @since 0.23.0
 */
class RuleLimits
{
    /**
     * @since 0.23.0
     */
    public function __construct(private readonly Usage $usage) {}

    /**
     * @since 0.23.0
     */
    public function limit(): ?int
    {
        $own = (int) config('docket.rules.max');
        $plan = $this->usage->limits()->rules;

        if ($own <= 0) {
            return $plan;
        }

        return $plan === null ? $own : min($own, $plan);
    }

    /**
     * Whether another rule may be added.
     *
     * @since 0.23.0
     */
    public function hasRoom(): bool
    {
        $limit = $this->limit();

        return $limit === null || Rule::query()->count() < $limit;
    }

    /**
     * Why no more rules can be added.
     *
     * @since 0.23.0
     */
    public function refusal(): string
    {
        return $this->usage->limits()->rules === 0
            ? __('Rules are not part of your plan.')
            : __('You have as many rules as your limit allows. Delete one first.');
    }
}
