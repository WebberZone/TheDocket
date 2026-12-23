<?php

namespace App\Services;

use App\Enums\Feature;
use App\Models\Item;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * A few unread links to read next, on the Dashboard and optionally by email.
 *
 * @since 0.22.0
 */
class Digest
{
    public const MODES = ['off', 'oldest', 'shortest', 'tag'];

    private const SIZE = 5;

    private const KEY = 'digest';

    private const SENT = 'digest.sent_on';

    /** The hour, in APP_TIMEZONE, from which the day's email goes out. */
    private const FROM_HOUR = 7;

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
     * Hosted libraries share the operator's mail, so the email is off there
     * unless the library has "digest.hosted" set.
     *
     * @since 0.22.0
     */
    public function emailAllowed(): bool
    {
        return ! config('docket.hosted') || (bool) Setting::query()->where('key', self::KEY.'.hosted')->value('value');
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

    /**
     * Send today's email if it is wanted, due and not already sent. The day is
     * claimed first: a failed send waits for tomorrow rather than risk two.
     *
     * @since 0.22.0
     */
    public function sendDue(): bool
    {
        if (! app(Features::class)->enabled(Feature::Digest)) {
            return false;
        }

        if (! $this->preferences()['email'] || ! $this->emailAllowed() || config('mail.default') === 'log' || now()->hour < self::FROM_HOUR) {
            return false;
        }

        $owner = User::query()->orderBy('id')->first();
        $items = $this->picks();

        if ($owner === null || $items->isEmpty() || ! $this->claimToday()) {
            return false;
        }

        // Links into Docket only, so no original or placeholder address is in it.
        $lines = $items->map(fn (Item $item): string => '- '.trim((string) preg_replace('/\s+/u', ' ', mb_scrub($item->displayTitle())))
            .($item->reading_time > 0 ? " ({$item->reading_time} min)" : '')."\n  ".route('items.show', $item));
        $body = "To read next:\n\n".$lines->implode("\n\n")."\n\nChange or turn off this email on your Dashboard: ".route('dashboard')."\n";

        // A title that is itself an address must not carry a reserved one.
        $body = (string) preg_replace('~https://(?:'.preg_quote(Item::EMAIL_HOST, '~').'|'.preg_quote(Item::PDF_HOST, '~').')/\S*~', '', $body);

        try {
            Mail::raw($body, fn ($message) => $message->to($owner->email)->subject(__('Your :app reading for today')));
        } catch (Throwable $e) {
            Log::warning('Could not send the daily digest.', ['exception' => $e::class]);

            return false;
        }

        return true;
    }

    private function claimToday(): bool
    {
        return (bool) Cache::lock('docket:digest', 30)->get(function (): bool {
            $today = today()->toDateString();

            if (Setting::query()->where('key', self::SENT)->value('value') === $today) {
                return false;
            }

            Setting::query()->updateOrCreate(['key' => self::SENT], ['value' => $today]);

            return true;
        });
    }
}
