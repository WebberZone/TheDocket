<?php

namespace App\Services\Restore;

use App\Enums\Feature;
use App\Enums\ItemSource;
use App\Exceptions\InvalidUrlException;
use App\Models\Feed;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Rule;
use App\Models\SavedView;
use App\Models\Tag;
use App\Services\Export\Preferences;
use App\Services\Features;
use App\Services\Feeds\FeedLimits;
use App\Services\ImportResult;
use App\Services\RuleLimits;
use App\Services\UrlNormaliser;

/**
 * Restores what an export carries besides links: preferences first, then, after
 * the links, lists, tags, saved views, feeds and rules. Whatever is already
 * here stays as it is.
 *
 * @since 0.23.0
 */
class SectionRestorer
{
    public function __construct(
        private readonly UrlNormaliser $normaliser,
        private readonly FeedLimits $limits,
        private readonly Preferences $preferences,
        private readonly RuleLimits $ruleLimits,
    ) {}

    /**
     * @since 0.23.0
     *
     * @param  array<array-key, mixed>  $sections  from the file, so trusted in nothing
     */
    public function restore(array $sections, ImportResult $result): void
    {
        $each = fn (string $key): array => array_values(array_filter((array) ($sections[$key] ?? []), 'is_array'));

        foreach ($each('lists') as $list) {
            $this->listId($list['name'] ?? null);
        }

        Tag::idsForNames(array_values(array_filter(array_column($each('tags'), 'name'), 'is_string')));

        // Not offered here at all, unlike a switch turned off, which keeps the data.
        $features = app(Features::class);
        $offered = function (Feature $feature, int $count) use ($features, $result): bool {
            if ($features->available($feature)) {
                return true;
            }

            $result->leaveOut($feature, $count);

            return false;
        };

        // First: a busy lock runs this whole step again, counts included.
        if ($offered(Feature::Feeds, count($each('feeds')))) {
            $this->limits->exclusively(fn () => array_map(fn (array $feed) => $this->feed($feed, $result), $each('feeds')));
        }

        if ($offered(Feature::SavedViews, count($each('views')))) {
            array_map($this->view(...), $each('views'));
        }

        if ($offered(Feature::Rules, count($each('rules')))) {
            array_map(fn (array $rule) => $this->rule($rule, $result), $each('rules'));
        }

        // The digest is restored with the preferences: this only says it was not.
        $digest = array_filter($each('preferences'), fn (array $preference): bool => ($preference['key'] ?? null) === 'digest'
            && ($preference['value']['mode'] ?? 'off') !== 'off');
        $offered(Feature::Digest, count($digest));
    }

    /**
     * Restored on their own, before the first link. Safe to run again, as a
     * setting already here is left alone.
     *
     * @since 0.23.0
     *
     * @param  array<array-key, mixed>  $sections  from the file, so trusted in nothing
     */
    public function preferences(array $sections): void
    {
        foreach (array_filter((array) ($sections['preferences'] ?? []), 'is_array') as $preference) {
            if (is_string($preference['key'] ?? null)) {
                $this->preferences->restore($preference['key'], $preference['value'] ?? null);
            }
        }
    }

    private function listId(mixed $name): ?int
    {
        $name = is_string($name) ? mb_substr(trim($name), 0, 100) : '';

        return $name === '' ? null : ReadingList::query()->firstOrCreate(['name' => $name])->id;
    }

    /**
     * @param  array<array-key, mixed>  $view
     */
    private function view(array $view): void
    {
        $name = is_string($view['name'] ?? null) ? mb_substr(trim($view['name']), 0, 100) : '';

        if ($name === '' || SavedView::query()->where('name', $name)->exists()) {
            return;
        }

        $time = $view['max_reading_time'] ?? null;

        SavedView::query()->create([
            'name' => $name,
            'sort' => in_array($view['sort'] ?? null, [...array_keys(Item::SORTS), 'relevance'], true) ? $view['sort'] : 'newest',
            'filters' => [
                'state' => in_array($view['state'] ?? null, ['inbox', 'archive', 'favourites', 'all'], true) ? $view['state'] : 'inbox',
                'max_reading_time' => is_int($time) && $time >= 1 && $time <= 1440 ? $time : null,
                'tag_ids' => Tag::idsForNames(array_slice(array_values(array_filter((array) ($view['tags'] ?? []), 'is_string')), 0, 50)),
                'source' => is_string($view['source'] ?? null) ? ItemSource::tryFrom($view['source'])?->value : null,
                'list_id' => $this->listId($view['list'] ?? null),
                'q' => is_string($view['q'] ?? null) ? mb_substr(trim($view['q']), 0, 200) : '',
            ],
        ]);
    }

    /**
     * With nothing seen and no backlog, the first check saves none of the
     * entries the feed already has.
     *
     * @param  array<array-key, mixed>  $feed
     */
    private function feed(array $feed, ImportResult $result): void
    {
        try {
            $url = $this->normaliser->clean(is_string($feed['url'] ?? null) ? $feed['url'] : '');
        } catch (InvalidUrlException) {
            return;
        }

        if (strlen($url) > 2048 || Feed::query()->where('url', $url)->exists()) {
            return;
        }

        if ($this->limits->subscriptionRoom() === 0) {
            $result->feedsSkipped++;

            return;
        }

        Feed::query()->create(['url' => $url, 'title' => is_string($feed['title'] ?? null) ? mb_substr($feed['title'], 0, 300) : null]);
    }

    /**
     * @param  array<array-key, mixed>  $rule
     */
    private function rule(array $rule, ImportResult $result): void
    {
        $value = is_string($rule['value'] ?? null) ? mb_substr(trim($rule['value']), 0, 200) : '';
        $tag = is_string($rule['tag'] ?? null) ? (Tag::cleanName($rule['tag']) ?: null) : null;
        $list = $this->listId($rule['list'] ?? null);

        if (! in_array($rule['field'] ?? null, Rule::FIELDS, true) || $value === '' || ($tag === null && $list === null)) {
            return;
        }

        $attributes = ['field' => $rule['field'], 'value' => $value, 'tag' => $tag, 'reading_list_id' => $list];

        if (Rule::query()->where($attributes)->exists()) {
            return;
        }

        if (! $this->ruleLimits->hasRoom()) {
            $result->rulesSkipped++;

            return;
        }

        Rule::query()->create($attributes);
    }
}
