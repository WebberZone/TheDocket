<?php

namespace App\Support;

use App\Enums\Area;
use App\Enums\Feature;
use App\Models\Item;
use App\Models\SavedView;
use App\Services\Email\EmailInbox;
use App\Services\Features;
use App\Services\Hooks;

/**
 * The menu, as one structure for the desktop and mobile copies.
 *
 * Groups are keyed "main" (always shown, no label), "library", "add" and
 * "manage", each with a "label" and its "items". An item has a "label",
 * "route", "pattern" (route names that mark it current), "icon" (a file in
 * resources/icons) and optionally "accent", "count", "parameters" and
 * "children". Add-ons change it through the "docket.navigation" filter.
 *
 * @since 0.23.0
 *
 * @phpstan-type Entry array{label: string, route: string, pattern: list<string>, icon: string, accent?: string, count?: int, active?: bool, parameters?: array<string, mixed>, children?: list<array<string, mixed>>}
 * @phpstan-type Group array{label: ?string, items: array<string, Entry>}
 */
class Navigation
{
    /** Saved views listed in the menu; the Saved views page has the rest. */
    private const SAVED_VIEWS = 5;

    /**
     * @since 0.23.0
     */
    public function __construct(
        private readonly Features $features,
        private readonly EmailInbox $email,
        private readonly Hooks $hooks,
    ) {}

    /**
     * The groups to draw, each with its "count" and whether it starts "open".
     *
     * @since 0.23.0
     *
     * @param  Item|null  $reading  the article open in the reader
     * @return array<string, array<string, mixed>>
     */
    public function groups(?Item $reading = null): array
    {
        $groups = (array) $this->hooks->filter('docket.navigation', $this->build());
        $readerRoute = request()->routeIs('items.show') && $reading !== null
            ? ($reading->isArchived() ? 'items.archive' : 'items.index')
            : null;
        $drawn = [];

        foreach ($groups as $key => $group) {
            if (($group['items'] ?? []) === []) {
                continue;
            }

            $open = false;
            $count = 0;

            foreach ($group['items'] as $name => $item) {
                $childActive = in_array(true, array_column($item['children'] ?? [], 'active'), true);
                $active = ! $childActive && ($item['active'] ?? (request()->routeIs(...$item['pattern']) || $item['route'] === $readerRoute));
                $group['items'][$name]['active'] = $active;
                $open = $open || $active || $childActive;
                $count += (int) ($item['count'] ?? 0);
            }

            $drawn[$key] = ['open' => $open, 'count' => $count] + $group;
        }

        return $drawn;
    }

    /**
     * @return array<string, Group>
     */
    private function build(): array
    {
        $on = $this->features->enabled(...);

        $main = [
            'dashboard' => $this->item(Area::Dashboard, 'Dashboard', 'dashboard', ['dashboard']),
            'inbox' => $this->item(Area::Inbox, 'Inbox', 'items.index', ['items.index'], Item::query()->unread()->count()),
            'favourites' => $this->item(Area::Favourites, 'Favourites', 'items.favourites', ['items.favourites']),
            'archive' => $this->item(Area::Archive, 'Archive', 'items.archive', ['items.archive']),
        ];

        $library = [
            'lists' => $this->item(Area::Lists, 'Lists', 'lists.index', ['lists.*']),
            'tags' => $this->item(Area::Tags, 'Tags', 'tags.index', ['tags.*', 'items.tagged']),
        ];

        if ($on(Feature::SavedViews)) {
            $library['saved-views'] = $this->item(Area::SavedViews, 'Saved views', 'saved-views.index', ['saved-views.*'])
                + ['children' => $this->savedViews()];
        }

        if ($on(Feature::Reminders)) {
            $library['reminders'] = $this->item(Area::Reminders, 'Reminders', 'follow-ups.index', ['follow-ups.*'], Item::dueReminders()->count());
        }

        if ($on(Feature::LinkChecks)) {
            $library['broken-links'] = $this->item(Area::BrokenLinks, 'Broken links', 'broken-links.index', ['broken-links.*'], Item::brokenLinks()->count());
        }

        if ($on(Feature::Media)) {
            $library['media'] = $this->item(Area::Media, 'Media library', 'media.index', ['media.*']);
        }

        $library['trash'] = $this->item(Area::Trash, 'Trash', 'trash.index', ['trash.*']);

        $add = ['capture' => $this->item(Area::Capture, 'Browser and phone', 'capture.index', ['capture.*'])];

        if ($on(Feature::EmailCapture)) {
            $add['email'] = $this->item(Area::Email, 'Email capture', 'email.index', ['email.*'], $this->email->pendingCount());
        }

        if ($on(Feature::Feeds)) {
            $add['feeds'] = $this->item(Area::Feeds, 'Feeds', 'feeds.index', ['feeds.*']);
        }

        $manage = ['settings' => $this->item(Area::Settings, 'Settings', 'settings.edit', ['settings.*'])];

        if ($on(Feature::Rules)) {
            $manage['rules'] = $this->item(Area::Rules, 'Rules', 'rules.index', ['rules.*']);
        }

        $manage['import'] = $this->item(Area::ImportExport, 'Import & export', 'import.index', ['import.*']);
        $manage['tools'] = $this->item(Area::Tools, 'Tools', 'tools.index', ['tools.*']);

        if (! config('docket.hosted')) {
            $manage['status'] = $this->item(Area::Status, 'System status', 'status', ['status']);
        }

        return [
            'main' => ['label' => null, 'items' => $main],
            'library' => ['label' => 'Library', 'items' => $library],
            'add' => ['label' => 'Add to Docket', 'items' => $add],
            'manage' => ['label' => 'Manage', 'items' => $manage],
        ];
    }

    /**
     * @param  list<string>  $pattern
     * @return Entry
     */
    private function item(Area $area, string $label, string $route, array $pattern, int $count = 0): array
    {
        return ['label' => __($label), 'route' => $route, 'pattern' => $pattern, 'icon' => $area->icon(), 'accent' => $area->accent(), 'count' => $count];
    }

    /**
     * @return list<array{label: string, route: string, parameters: array<string, mixed>, active: bool}>
     */
    private function savedViews(): array
    {
        $current = request()->routeIs('saved-views.show') ? request()->route('savedView') : null;

        return SavedView::query()->select(['id', 'name'])->orderBy('name')->limit(self::SAVED_VIEWS)->get()
            ->map(fn (SavedView $view): array => [
                'label' => $view->name,
                'route' => 'saved-views.show',
                'parameters' => ['savedView' => $view->id],
                'active' => $current instanceof SavedView && $current->is($view),
            ])->values()->all();
    }
}
