<?php

namespace App\Services\Assistants;

use App\Enums\Feature;
use App\Enums\ItemSource;
use App\Exceptions\UsageLimitReached;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Models\User;
use App\Services\ExtensionPairing;
use App\Services\Features;
use App\Services\Hooks;
use App\Services\ItemSaver;
use App\Services\UrlNormaliser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * What an assistant the owner allowed may change: save a link, organize it, and
 * move it to the Trash. Nothing is deleted for good, overwritten or published.
 *
 * @since 0.25.0
 */
class OrganizingTools
{
    private const MAX_NAMES = 20;

    private const MAX_NAME = 100;

    /**
     * @since 0.25.0
     */
    public function __construct(private readonly ItemSaver $saver, private readonly UrlNormaliser $normaliser, private readonly Features $features, private readonly Hooks $hooks) {}

    /**
     * Whether assistants may save and organize now: the owner switches it on under
     * Settings, AI assistants, and an add-on can still refuse an account with the
     * `docket.assistants.write` filter.
     *
     * @since 0.25.0
     */
    public function offered(?User $user): bool
    {
        return (bool) settings('assistants.write') && $this->hooks->filter('docket.assistants.write', true, $user) === true;
    }

    /**
     * The owner’s individual grant and the current global/hosted policy must both permit writes.
     *
     * @since 0.28.0
     */
    public function granted(?User $user, PersonalAccessToken $token): bool
    {
        return in_array(ExtensionPairing::LIBRARY_WRITE, $token->abilities ?? [], true) && $this->offered($user);
    }

    /**
     * @since 0.25.0
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
    {
        $names = ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => self::MAX_NAME], 'maxItems' => self::MAX_NAMES];
        $note = $this->features->enabled(Feature::Notes) ? ['note' => ['type' => 'string', 'description' => 'Added after any note already there.']] : [];

        return [
            $this->definition('save_link', 'Save a link', 'Save a web address to the library. A link already saved, also one in the Trash, moves back to the top of the Inbox. Lists must already exist, and neither lists nor tags may be public.', [
                'url' => ['type' => 'string', 'maxLength' => 2048], 'title' => ['type' => 'string', 'maxLength' => 1000], 'tags' => $names, 'lists' => $names,
            ] + $note, ['url'], destructive: false, openWorld: true),
            $this->definition('update_link', 'Organize a saved link', 'Change one saved link: add or remove tags, add it to lists, archive it or move it back to the Inbox, mark or unmark it as a favorite, or add to its note. Lists must already exist, and neither lists nor tags may be public.', [
                'id' => ['type' => 'string'], 'add_tags' => $names, 'remove_tags' => $names, 'add_to_lists' => $names, 'archived' => ['type' => 'boolean'], 'favorite' => ['type' => 'boolean'],
            ] + $note, ['id'], destructive: true, openWorld: false),
            $this->definition('trash_link', 'Move a link to the Trash', 'Move one saved link to the Trash, where its owner can restore it for 30 days. Links on public pages or feeds are refused.', ['id' => ['type' => 'string']], ['id'], destructive: true, openWorld: false),
        ];
    }

    /**
     * @since 0.25.0
     */
    public function has(string $name): bool
    {
        return in_array($name, ['save_link', 'update_link', 'trash_link'], true);
    }

    /**
     * Run a tool. Null means there is nothing with the id asked for.
     *
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     * @return array<string, mixed>|null
     *
     * @throws InvalidArgumentException for anything refused; nothing is changed
     */
    public function call(string $name, array $arguments): ?array
    {
        try {
            return match ($name) {
                'save_link' => $this->save($arguments),
                'update_link' => $this->update($arguments),
                default => $this->trash($arguments),
            };
        } catch (UsageLimitReached $e) {
            throw new InvalidArgumentException($e->getMessage(), previous: $e);
        } catch (ValidationException $e) {
            throw new InvalidArgumentException($e->getMessage(), previous: $e);
        }
    }

    /**
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function save(array $arguments): array
    {
        $url = $this->text($arguments, 'url', 2048);

        if ($url === null) {
            throw new InvalidArgumentException('url is required.');
        }

        $title = $this->text($arguments, 'title', 1000);
        $tags = $this->privateTags($arguments, 'tags');
        $lists = $this->lists($arguments, 'lists');
        $note = $this->note($arguments);

        // A title given now must not appear on a page already shared.
        $existing = Item::withTrashed()->where('normalized_url', $this->normaliser->normalise($this->normaliser->clean($url)))->first();
        $shared = $existing !== null && $this->isShared($existing);

        // Saving restores it, which would put it back on the public page.
        if ($shared && $existing->trashed()) {
            throw new InvalidArgumentException('That link is in the Trash and belongs to something public, so only its owner can restore it.');
        }

        $result = $this->saver->save($url, $shared ? null : $title, $tags, ItemSource::Api, $note);
        $result->item->readingLists()->syncWithoutDetaching($lists);

        return ['created' => $result->created] + $this->state($result->item);
    }

    /**
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    private function update(array $arguments): ?array
    {
        $item = $this->find($arguments);

        if ($item === null) {
            return null;
        }

        $add = $this->privateTags($arguments, 'add_tags');
        $remove = array_map(Tag::slugFor(...), $this->names($arguments, 'remove_tags'));
        $lists = $this->lists($arguments, 'add_to_lists');
        $note = $this->note($arguments);
        $archived = $this->flag($arguments, 'archived');
        $favorite = $this->flag($arguments, 'favorite');

        DB::transaction(function () use ($item, $add, $remove, $lists, $note, $archived, $favorite): void {
            if ($note !== null) {
                $item->forceFill(['note' => $this->saver->addNote($item->note, Item::noteText($note))])->save();
            }

            $item->attachTagNames($add);

            if ($remove !== []) {
                $item->tags()->detach(Tag::query()->whereIn('slug', $remove)->pluck('id'));
            }

            $item->readingLists()->syncWithoutDetaching($lists);

            if ($archived !== null && $archived !== $item->isArchived()) {
                $archived ? $item->archive() : $item->unarchive();
            }

            if ($favorite !== null && $favorite !== $item->is_favourite) {
                $item->setFavourite($favorite);
            }
        });

        return $this->state($item);
    }

    /**
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    private function trash(array $arguments): ?array
    {
        $item = $this->find($arguments);

        if ($item === null) {
            return null;
        }

        // Trashing would take it off the public page.
        if ($this->isShared($item)) {
            throw new InvalidArgumentException('That link is on a public page or feed, so only its owner can move it to the Trash.');
        }

        $state = $this->state($item);
        $item->delete();

        return $state + ['trashed' => true];
    }

    /**
     * A link by id, never one in the Trash.
     *
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     */
    private function find(array $arguments): ?Item
    {
        $id = $arguments['id'] ?? null;

        if (! is_string($id)) {
            throw new InvalidArgumentException('id must be a string.');
        }

        return preg_match('/^[1-9]\d{0,17}\z/', $id) === 1 ? Item::query()->find((int) $id) : null;
    }

    /**
     * @since 0.25.0
     *
     * @return array<string, mixed>
     */
    private function state(Item $item): array
    {
        $item->load(['tags', 'readingLists']);

        return [
            'id' => (string) $item->id,
            'title' => $item->displayTitle(),
            'url' => $item->originalUrl() ?? route('items.show', $item),
            'tags' => $item->tags->pluck('name')->all(),
            'lists' => $item->readingLists->pluck('name')->all(),
            'status' => $item->status->value,
            'favorite' => (bool) $item->is_favourite,
        ];
    }

    /**
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     */
    private function text(array $arguments, string $key, int $limit): ?string
    {
        $value = $arguments[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_string($value) || mb_strlen($value) > $limit) {
            throw new InvalidArgumentException("{$key} must be text of up to {$limit} characters.");
        }

        return trim($value) === '' ? null : $value;
    }

    /**
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     */
    private function note(array $arguments): ?string
    {
        $note = $this->text($arguments, 'note', Item::MAX_NOTE);

        if ($note !== null && ! $this->features->enabled(Feature::Notes)) {
            throw new InvalidArgumentException('Notes are switched off.');
        }

        return $note;
    }

    /**
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     * @return list<string>
     */
    private function names(array $arguments, string $key): array
    {
        $names = $arguments[$key] ?? [];

        if (! is_array($names) || count($names) > self::MAX_NAMES || array_filter($names, fn (mixed $name): bool => ! is_string($name) || mb_strlen($name) > self::MAX_NAME) !== []) {
            throw new InvalidArgumentException("{$key} must be a list of up to ".self::MAX_NAMES.' names.');
        }

        return Tag::parseList($names);
    }

    /**
     * Tag names to add. A tag with a public feed is refused, as adding it
     * would publish the link.
     *
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     * @return list<string>
     */
    private function privateTags(array $arguments, string $key): array
    {
        $names = $this->names($arguments, $key);
        $public = Tag::query()->whereNotNull('feed_token')->whereIn('slug', array_map(Tag::slugFor(...), $names))->value('name');

        if ($public !== null) {
            throw new InvalidArgumentException("The tag {$public} has a public feed, so only its owner can add it.");
        }

        return $names;
    }

    /**
     * Whether a public page or feed holds the link.
     *
     * @since 0.25.0
     */
    private function isShared(Item $item): bool
    {
        return $item->readingLists()->where(fn ($query) => $query->whereNotNull('share_token')->orWhereNotNull('feed_token'))->exists()
            || $item->tags()->whereNotNull('feed_token')->exists();
    }

    /**
     * The ids of the named lists. A public list is refused, as adding to it
     * would publish the link.
     *
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     * @return list<int>
     */
    private function lists(array $arguments, string $key): array
    {
        $ids = [];
        $all = null;

        foreach ($this->listNames($arguments, $key) as $name) {
            $all ??= ReadingList::query()->get();
            $found = $all->filter(fn (ReadingList $list): bool => mb_strtolower($list->name) === mb_strtolower(trim($name)));

            if ($found->isEmpty()) {
                throw new InvalidArgumentException("There is no list called {$name}.");
            }

            foreach ($found as $list) {
                if ($list->share_token !== null || $list->feed_token !== null) {
                    throw new InvalidArgumentException("{$list->name} is public, so only its owner can add to it.");
                }

                $ids[] = $list->id;
            }
        }

        return $ids;
    }

    /**
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     * @return list<string>
     */
    private function listNames(array $arguments, string $key): array
    {
        $names = $arguments[$key] ?? [];

        if (! is_array($names) || count($names) > self::MAX_NAMES || array_filter($names, fn (mixed $name): bool => ! is_string($name) || mb_strlen($name) > 255) !== []) {
            throw new InvalidArgumentException("{$key} must be a list of up to ".self::MAX_NAMES.' names.');
        }

        return array_values($names);
    }

    /**
     * @since 0.25.0
     *
     * @param  array<array-key, mixed>  $arguments
     */
    private function flag(array $arguments, string $key): ?bool
    {
        $value = $arguments[$key] ?? null;

        if ($value !== null && ! is_bool($value)) {
            throw new InvalidArgumentException("{$key} must be true or false.");
        }

        return $value;
    }

    /**
     * @since 0.25.0
     *
     * @param  array<string, mixed>  $properties
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    private function definition(string $name, string $title, string $description, array $properties, array $required, bool $destructive, bool $openWorld): array
    {
        return [
            'name' => $name,
            'title' => $title,
            'description' => $description,
            'inputSchema' => ['type' => 'object', 'properties' => $properties, 'required' => $required],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => $destructive, 'openWorldHint' => $openWorld],
        ];
    }
}
