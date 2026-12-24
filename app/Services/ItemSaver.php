<?php

namespace App\Services;

use App\Enums\Feature;
use App\Enums\ItemSource;
use App\Enums\ItemStatus;
use App\Exceptions\InvalidUrlException;
use App\Exceptions\UsageLimitReached;
use App\Models\Item;
use App\Models\Tag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * The one way a link gets saved, shared by the paste form, bookmarklet,
 * share target and API. Pocket imports use PocketImporter instead, because
 * they must keep the original dates and status.
 *
 * De-duplication is on the normalized URL. Saving a link that is already
 * there works the way Pocket did: the item moves back to the top of the
 * unread list (keeping its tags, article and favorite) and any new tags
 * are added. A link in the Trash is restored the same way. A note is added
 * after the one already there.
 */
class ItemSaver
{
    public function __construct(protected UrlNormaliser $normaliser) {}

    /**
     * @param  string|iterable<mixed>|null  $tags
     *
     * @throws InvalidUrlException
     * @throws UsageLimitReached
     * @throws ValidationException when the note would be too long; nothing is changed
     */
    public function save(string $url, ?string $title = null, string|iterable|null $tags = [], ItemSource $source = ItemSource::Web, ?string $note = null): SaveResult
    {
        $url = $this->normaliser->clean($url);
        $normalised = $this->normaliser->normalise($url);
        $title = $this->cleanTitle($title);
        $tagNames = Tag::parseList($tags);
        $note = app(Features::class)->enabled(Feature::Notes) ? Item::noteText($note) : '';

        $existing = Item::withTrashed()->where('normalized_url', $normalised)->first();

        if ($existing !== null) {
            return $this->resave($existing, $title, $tagNames, $note);
        }

        // Refused here, before anything is stored.
        $newNote = $this->addNote(null, $note);

        $usage = app(Usage::class);

        $item = $usage->exclusively(function () use ($usage, $url, $normalised, $title, $source, $newNote): ?Item {
            $usage->assertCanSave();

            try {
                $item = Item::query()->create([
                    'url' => $url,
                    'normalized_url' => $normalised,
                    'title' => $title,
                    'source' => $source,
                    'note' => $newNote,
                ]);
            } catch (UniqueConstraintViolationException) {
                return null;
            }

            $usage->recordSave();

            return $item;
        });

        if ($item === null) {
            // Saved twice at the same moment (a double-tapped share sheet).
            return $this->resave(
                Item::withTrashed()->where('normalized_url', $normalised)->firstOrFail(),
                $title,
                $tagNames,
                $note
            );
        }
        $item->attachTagNames($tagNames);
        app(Rules::class)->apply($item);

        app(FetchDispatcher::class)->dispatch($item);

        return new SaveResult($item, true);
    }

    /**
     * @param  list<string>  $tagNames
     */
    protected function resave(Item $item, ?string $title, array $tagNames, string $note): SaveResult
    {
        $note = $this->addNote($item->note, $note);

        $item->forceFill([
            'note' => $note,
            'status' => ItemStatus::Unread,
            'archived_at' => null,
            'added_at' => now(),
            'deleted_at' => null,
        ]);

        if ($title !== null && trim((string) $item->title) === '') {
            $item->title = $title;
        }

        $item->save();
        $item->attachTagNames($tagNames);

        return new SaveResult($item, false);
    }

    /**
     * The note after this save: the new text goes after a blank line, unless
     * it is already there as a whole block.
     *
     * @since 0.23.0
     *
     * @param  string  $new  from Item::noteText(), at full length
     *
     * @throws ValidationException rather than cut or lose typed text
     */
    protected function addNote(?string $existing, string $new): ?string
    {
        if ($new === '' || ($existing !== null && str_contains("\n\n".$existing."\n\n", "\n\n".$new."\n\n"))) {
            return $existing;
        }

        $note = $existing === null ? $new : $existing."\n\n".$new;

        if (mb_strlen($note) > Item::MAX_NOTE) {
            $max = ['max' => number_format(Item::MAX_NOTE)];

            throw ValidationException::withMessages(['note' => $existing === null
                ? __('A note can be at most :max characters.', $max)
                : __('This link already has a note, and adding this one would make it longer than :max characters.', $max)]);
        }

        return $note;
    }

    protected function cleanTitle(?string $title): ?string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', (string) $title));

        return $title === '' ? null : mb_substr($title, 0, 1000);
    }
}
