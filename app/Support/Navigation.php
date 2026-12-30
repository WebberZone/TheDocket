<?php

namespace App\Support;

use App\Enums\Area;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\SettingsSection;
use App\Models\Item;
use App\Services\Email\EmailInbox;
use App\Services\Features;
use App\Services\Hooks;
use App\Services\Permissions;

/**
 * The menu, as one structure for the desktop and mobile copies.
 *
 * Groups are keyed "main" (always shown, no label), "library", "add",
 * "manage" and "admin" (only with something in it), each with a "label", an "icon" (a file in resources/icons), an
 * "accent" and its "items". An item has a "label", "route", "pattern" (route
 * names that mark it current) and optionally "count" and "parameters". Only
 * items in "main" show an "icon" and "accent" of their own.
 * Add-ons change it through the "docket.navigation" filter.
 *
 * @since 0.23.0
 *
 * @phpstan-type Entry array{label: string, route: string, pattern: list<string>, icon?: string, accent?: string, count?: int, active?: bool, parameters?: array<string, mixed>}
 * @phpstan-type Group array{label: ?string, icon?: string, accent?: string, items: array<string, Entry>}
 */
class Navigation
{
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
                $active = $item['active'] ?? (request()->routeIs(...$item['pattern']) || $item['route'] === $readerRoute);
                $group['items'][$name]['active'] = $active;
                $open = $open || $active;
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
            'favourites' => $this->item(Area::Favourites, 'Favorites', 'items.favourites', ['items.favourites']),
            'archive' => $this->item(Area::Archive, 'Archive', 'items.archive', ['items.archive']),
        ];

        $library = [
            'lists' => $this->item(Area::Lists, 'Lists', 'lists.index', ['lists.*']),
            'tags' => $this->item(Area::Tags, 'Tags', 'tags.index', ['tags.*', 'items.tagged']),
        ];

        if ($on(Feature::SavedViews)) {
            $library['views'] = $this->item(Area::SavedViews, 'Views', 'saved-views.index', ['saved-views.*']);
        }

        if ($on(Feature::Reminders)) {
            $library['reminders'] = $this->item(Area::Reminders, 'Reminders', 'reminders.index', ['reminders.*'], Item::dueReminders()->count());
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

        // Settings and Admin settings share their route names.
        $section = request()->route('section');
        $onAdmin = $section instanceof SettingsSection && $section->isAdmin();

        $manage = [
            'settings' => $this->item(Area::Settings, 'Settings', 'settings.edit', ['settings.*']) + ['active' => request()->routeIs('settings.*') && ! $onAdmin],
            'import' => $this->item(Area::ImportExport, 'Import & export', 'import.index', ['import.*']),
            'storage' => $this->item(Area::Storage, 'Storage', 'storage.index', ['storage.*']),
        ];

        $admin = [];
        $permissions = app(Permissions::class);

        if (array_filter(SettingsSection::available(), fn (SettingsSection $tab): bool => $tab->isAdmin()) !== []) {
            $admin['admin-settings'] = $this->item(Area::Settings, 'Admin settings', 'settings.admin', ['settings.admin']) + ['active' => $onAdmin];
        }

        if ($permissions->allows(Permission::RunTools)) {
            $admin['tools'] = $this->item(Area::Tools, 'Tools', 'tools.index', ['tools.*']);
        }

        if (! config('docket.hosted') && $permissions->allows(Permission::InstallUpdates)) {
            $admin['addons'] = $this->item(Area::Addons, 'Add-ons', 'addons.index', ['addons.*']);
        }

        if ($permissions->allows(Permission::ViewStatus)) {
            $admin['status'] = $this->item(Area::Status, 'System status', 'status', ['status']);
        }

        return [
            'main' => ['label' => null, 'items' => $main],
            'library' => ['label' => 'Library', 'icon' => 'folder', 'accent' => 'text-indigo-300', 'items' => $library],
            'add' => ['label' => __('Add to :app'), 'icon' => 'plus', 'accent' => 'text-emerald-300', 'items' => $add],
            'manage' => ['label' => 'Manage', 'icon' => 'adjustments-horizontal', 'accent' => 'text-slate-300', 'items' => $manage],
            'admin' => ['label' => 'Admin', 'icon' => 'wrench', 'accent' => 'text-slate-300', 'items' => $admin],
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
}
