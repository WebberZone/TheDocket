<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Setting;
use App\Models\Tag;
use Illuminate\Support\Collection;

/**
 * A few unread links to read next, on the Dashboard and, through DailyEmail,
 * optionally by email.
 *
 * @since 0.22.0
 */
class Digest
{
    public const MODES = ['off', 'oldest', 'shortest', 'tag'];

    private const SIZE = 5;

    private const KEY = 'digest';

    /**
     * @since 0.22.0
     *
     * @return array{mode: string, tag_id: int|null, email: bool}
     */
    public function preferences(): array
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');
        $value = is_array($value) ? $value : [];

        return [
            'mode' => in_array($value['mode'] ?? null, self::MODES, true) ? $value['mode'] : 'off',
            'tag_id' => isset($value['tag_id']) ? (int) $value['tag_id'] : null,
            'email' => (bool) ($value['email'] ?? false),
        ];
    }

    /**
     * @since 0.22.0
     */
    public function save(string $mode, ?int $tagId, bool $email): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => [
            'mode' => $mode,
            'tag_id' => $mode === 'tag' ? $tagId : null,
            'email' => $email && $this->emailAllowed(),
        ]]);
    }

    /**
     * Whether this library may have an email at all.
     *
     * @since 0.22.0
     */
    public function emailAllowed(): bool
    {
        return app(DailyEmail::class)->allowed();
    }

    /**
     * @since 0.22.0
     *
     * @return Collection<int, Item>
     */
    public function picks(): Collection
    {
        ['mode' => $mode, 'tag_id' => $tagId] = $this->preferences();
        $tag = $mode === 'tag' && $tagId !== null ? Tag::query()->find($tagId) : null;

        if ($mode === 'off' || ($mode === 'tag' && $tag === null)) {
            return new Collection();
        }

        $query = Item::query()->withoutBodies()->unread();

        if ($tag !== null) {
            $query->tagged($tag);
        }

        if ($mode === 'shortest') {
            // Nothing is known about the length of a link with no article.
            $query->where('reading_time', '>', 0)->orderBy('reading_time');
        }

        return $query->orderBy('added_at')->orderBy('id')->limit(self::SIZE)->get()->toBase();
    }
}
