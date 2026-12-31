<?php

namespace App\Support;

use App\Enums\Feature;
use App\Enums\SettingsSection;
use App\Models\ReadingList;
use App\Models\SavedView;
use App\Models\Tag;
use App\Models\User;
use App\Services\Features;
use App\Services\Hooks;

/**
 * What the command palette offers. An entry has a "group", a "label" and
 * either a "url" to go to or an "action" the page runs, shown only where the
 * page can run it. "keys" names a single-key shortcut.
 * Add-ons change it through the "docket.commands" filter.
 *
 * @since 0.31.0
 *
 * @phpstan-type Command array{group: string, label: string, url?: string, action?: string, keys?: string}
 */
class CommandPalette
{
    /**
     * @since 0.31.0
     */
    public function __construct(
        private readonly Navigation $navigation,
        private readonly Features $features,
        private readonly Hooks $hooks,
    ) {}

    /**
     * Every entry, keyed by a name an add-on can remove it by.
     *
     * @since 0.31.0
     *
     * @return array<string, Command>
     */
    public function commands(?User $user): array
    {
        return (array) $this->hooks->filter('docket.commands', $this->actions() + $this->pages() + $this->library(), $user);
    }

    /**
     * @return array<string, Command>
     */
    private function actions(): array
    {
        $actions = [
            'save' => [__('Save a link'), null],
            'open' => [__('Open the link'), 'o'],
            'archive' => [__('Archive, or move back to the Inbox'), 'e'],
            'favourite' => [__('Add to or remove from favorites'), 'f'],
            'tag' => [__('Add tags'), 't'],
            'delete' => [__('Delete'), '#'],
            'undo' => [__('Undo an archive or delete'), 'u'],
            'help' => [__('Keyboard shortcuts'), '?'],
        ];
        $commands = [];

        foreach ($actions as $action => [$label, $keys]) {
            $commands[$action] = ['group' => __('Action'), 'label' => $label, 'action' => $action] + ($keys === null ? [] : ['keys' => $keys]);
        }

        return $commands;
    }

    /**
     * @return array<string, Command>
     */
    private function pages(): array
    {
        $commands = [];

        foreach ($this->navigation->groups() as $key => $group) {
            foreach ($group['items'] as $name => $item) {
                $commands["page-{$key}-{$name}"] = [
                    'group' => $group['label'] === null ? __('Page') : __($group['label']),
                    'label' => $item['label'],
                    'url' => route($item['route'], $item['parameters'] ?? []),
                ];
            }
        }

        $commands['search'] = ['group' => __('Page'), 'label' => __('Search'), 'url' => route('items.search'), 'keys' => '/'];
        $commands['profile'] = ['group' => __('Page'), 'label' => __('Profile'), 'url' => route('profile.edit')];

        foreach (SettingsSection::available() as $section) {
            $commands['settings-'.$section->value] = [
                'group' => $section->isAdmin() ? __('Admin settings') : __('Settings'),
                'label' => __($section->label()),
                'url' => route('settings.show', $section),
            ];
        }

        return $commands;
    }

    /**
     * The person's own lists, tags and saved views.
     *
     * @return array<string, Command>
     */
    private function library(): array
    {
        $commands = [];

        foreach (ReadingList::query()->orderBy('name')->get(['id', 'name']) as $list) {
            $commands['list-'.$list->id] = ['group' => __('List'), 'label' => $list->name, 'url' => route('lists.show', $list)];
        }

        foreach (Tag::query()->orderBy('name')->get(['id', 'name']) as $tag) {
            $commands['tag-'.$tag->id] = ['group' => __('Tag'), 'label' => $tag->name, 'url' => route('items.tagged', $tag->id)];
        }

        if ($this->features->enabled(Feature::SavedViews)) {
            foreach (SavedView::query()->orderBy('name')->get(['id', 'name']) as $view) {
                $commands['view-'.$view->id] = ['group' => __('View'), 'label' => $view->name, 'url' => route('saved-views.show', $view->id)];
            }
        }

        return $commands;
    }
}
