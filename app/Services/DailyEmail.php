<?php

namespace App\Services;

use App\Enums\Feature;
use App\Mail\DailyReading;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Support\DisplayDate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * The one email a day a library may get: reminders that are due and the daily
 * digest's picks. Also holds the hour it goes out and whether reminders are in it.
 *
 * @since 0.23.0
 */
class DailyEmail
{
    public const DEFAULT_HOUR = 7;

    /** Reminders listed by name; the rest are counted. */
    private const LISTED = 20;

    private const KEY = 'daily_email';

    private const SENT = 'daily_email.sent_on';

    /**
     * @since 0.23.0
     *
     * @return array{hour: int, reminders: bool}
     */
    public function preferences(): array
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');
        $value = is_array($value) ? $value : [];
        $hour = $value['hour'] ?? null;

        return [
            'hour' => is_int($hour) && $hour >= 0 && $hour <= 23 ? $hour : self::DEFAULT_HOUR,
            'reminders' => (bool) ($value['reminders'] ?? false),
        ];
    }

    /**
     * Change what is given and keep the rest.
     *
     * @since 0.23.0
     */
    public function save(?int $hour = null, ?bool $reminders = null): void
    {
        $current = $this->preferences();

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => [
            'hour' => $hour ?? $current['hour'],
            'reminders' => $reminders === null ? $current['reminders'] : $reminders && $this->allowed(),
        ]]);
    }

    /**
     * Hosted libraries share the operator's mail, so the email is off there
     * unless the library has "digest.hosted" set.
     *
     * @since 0.23.0
     */
    public function allowed(): bool
    {
        return ! config('docket.hosted') || (bool) Setting::query()->where('key', 'digest.hosted')->value('value');
    }

    /**
     * Send today's email if it has anything in it, is due and is not already
     * sent. The day is claimed first: a failed send waits for tomorrow rather
     * than risk two.
     *
     * @since 0.23.0
     */
    public function sendDue(): bool
    {
        $preferences = $this->preferences();

        if (! $this->allowed() || config('mail.default') === 'log' || now()->hour < $preferences['hour']) {
            return false;
        }

        $features = app(Features::class);
        $digest = app(Digest::class);
        $due = $preferences['reminders'] && $features->enabled(Feature::Reminders)
            ? Item::dueReminders()->whereNull('items.reminder_emailed_at')->orderBy('remind_on')->orderBy('id')->pluck('id')
            : new Collection();
        $picks = $features->enabled(Feature::Digest) && $digest->preferences()['email']
            ? $digest->picks()->reject(fn (Item $item): bool => $due->contains($item->id))
            : new Collection();
        $owner = User::query()->orderBy('id')->first();

        if ($owner === null || ($due->isEmpty() && $picks->isEmpty()) || ! $this->claimToday()) {
            return false;
        }

        $listed = Item::query()->withoutBodies()->whereIn('id', $due->take(self::LISTED))->orderBy('remind_on')->orderBy('id')->get();

        try {
            Mail::to($owner->email)->send(new DailyReading(
                $listed->map($this->entry(...))->all(),
                max(0, $due->count() - $listed->count()),
                $picks->map($this->entry(...))->values()->all(),
            ));
        } catch (Throwable $e) {
            Log::warning('Could not send the daily email.', ['exception' => $e::class]);

            return false;
        }

        // Query builder, so that being emailed does not count as an edit.
        $due->chunk(500)->each(fn (Collection $ids) => Item::dueReminders()->whereIn('items.id', $ids)->toBase()->update(['reminder_emailed_at' => now()]));

        return true;
    }

    /**
     * A link as the email lists it. It points into Docket only.
     *
     * @return array{title: string, url: string, site: string, excerpt: string, meta: string}
     */
    private function entry(Item $item): array
    {
        $title = $this->line($item->displayTitle());
        $due = $item->remind_on !== null && $item->remind_on->isBefore(today())
            ? __('Due :date', ['date' => DisplayDate::long($item->remind_on)])
            : '';

        return [
            'title' => $title !== '' ? $title : __('Untitled'),
            'url' => route('items.show', $item),
            'site' => $this->line($item->site_name),
            'excerpt' => Str::limit($this->line($item->excerpt), 140, '…', preserveWords: true),
            'meta' => implode(' · ', array_filter([$item->reading_time > 0 ? __(':count min', ['count' => $item->reading_time]) : '', $due])),
        ];
    }

    /**
     * Text on one line, without the reserved address an email or uploaded PDF
     * is stored under.
     */
    private function line(?string $text): string
    {
        $text = preg_replace('~https://(?:'.preg_quote(Item::EMAIL_HOST, '~').'|'.preg_quote(Item::PDF_HOST, '~').')/\S*~', '', mb_scrub((string) $text));

        return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    }

    private function claimToday(): bool
    {
        return (bool) Cache::lock('docket:daily-email', 30)->get(function (): bool {
            $today = today()->toDateString();

            if (Setting::query()->where('key', self::SENT)->value('value') === $today) {
                return false;
            }

            Setting::query()->updateOrCreate(['key' => self::SENT], ['value' => $today]);

            return true;
        });
    }
}
