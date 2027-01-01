<?php

namespace App\Models;

use App\Enums\Feature;
use App\Enums\FetchStatus;
use App\Enums\ItemSource;
use App\Enums\ItemStatus;
use App\Services\Features;
use App\Support\DisplayDate;
use Closure;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * A saved link and, once the fetch job has run, its extracted article.
 *
 * @property int $id
 * @property string $url
 * @property string $normalized_url
 * @property string|null $resolved_url
 * @property string|null $title
 * @property string|null $author
 * @property string|null $site_name
 * @property string|null $excerpt
 * @property string|null $lead_image_url
 * @property string|null $lead_image_path
 * @property string|null $screenshot_path
 * @property string|null $screenshot_status
 * @property Carbon|null $screenshot_requested_at
 * @property Carbon|null $screenshot_at
 * @property string|null $content_html
 * @property string|null $content_text
 * @property string|null $pdf_hash
 * @property string|null $pdf_text_hash
 * @property string|null $pdf_text_note
 * @property int $word_count
 * @property int $reading_time
 * @property string|null $language
 * @property Carbon|null $published_at
 * @property ItemStatus $status
 * @property Carbon|null $archived_at
 * @property bool $is_favourite
 * @property Carbon|null $favourited_at
 * @property float $read_progress
 * @property Carbon|null $last_read_at
 * @property ItemSource $source
 * @property FetchStatus $fetch_status
 * @property string|null $fetch_error
 * @property int $fetch_attempts
 * @property Carbon|null $fetched_at
 * @property Carbon|null $added_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $link_next_check_at
 * @property Carbon|null $link_checked_at
 * @property int $link_failures
 * @property Carbon|null $link_broken_at
 * @property string|null $link_error
 * @property Carbon|null $remind_on
 * @property Carbon|null $reminder_emailed_at
 * @property string|null $ai_summary
 * @property string|null $ai_summary_hash
 * @property list<string>|null $ai_tags
 * @property string|null $ai_tags_hash
 * @property string|null $note
 * @property-read string|null $highlight_notes kept by triggers, for search only
 * @property string|null $readwise_note_hash
 * @property string|null $notion_note_hash
 * @property string|null $notion_note_block_id
 * @property-read Collection<int, Tag> $tags
 * @property-read Collection<int, ReadingList> $readingLists
 */
class Item extends Model
{
    /**
     * Reserved by RFC 2606, so it can never resolve.
     *
     * @since 0.22.0
     */
    public const EMAIL_HOST = 'email.invalid';

    /**
     * Stands for the address of an uploaded PDF; nothing is ever fetched from it.
     *
     * @since 0.22.0
     */
    public const PDF_HOST = 'pdf.invalid';

    /**
     * The longest note a link holds, in characters.
     *
     * @since 0.23.0
     */
    public const MAX_NOTE = 10000;

    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * The disk article images are stored on. It is the private local disk:
     * images are only ever served through the authenticated image route.
     */
    public const DISK = 'local';

    /**
     * The disk holding article images: DISK unless a library moves its media.
     *
     * @since 0.22.0
     */
    public static function disk(): string
    {
        return (string) config('docket.media.disk', self::DISK);
    }

    /**
     * The most words, and the most tags, one search uses.
     *
     * @since 0.24.0
     */
    public const SEARCH_TERMS = 12;

    /**
     * Sort orders the lists offer, keyed by their query-string value.
     */
    public const SORTS = [
        'newest' => 'Newest',
        'oldest' => 'Oldest',
        'longest' => 'Longest',
    ];

    /**
     * Every column except the two article bodies, which can run to
     * hundreds of kilobytes each: what lists, bulk actions and the CSV
     * export select.
     */
    public const LIST_COLUMNS = [
        'id', 'url', 'normalized_url', 'resolved_url', 'title', 'author',
        'site_name', 'excerpt', 'lead_image_url', 'lead_image_path', 'screenshot_path',
        'word_count', 'reading_time', 'language', 'published_at', 'status',
        'archived_at', 'is_favourite', 'favourited_at', 'read_progress',
        'last_read_at', 'source', 'fetch_status', 'fetch_error',
        'fetch_attempts', 'fetched_at', 'added_at', 'created_at', 'updated_at', 'deleted_at',
        'link_failures', 'link_broken_at', 'link_error', 'remind_on', 'reminder_emailed_at', 'notion_page_id',
        'note', 'readwise_note_hash', 'notion_note_hash', 'notion_note_block_id',
    ];

    protected $fillable = [
        'url',
        'normalized_url',
        'resolved_url',
        'title',
        'author',
        'site_name',
        'excerpt',
        'lead_image_url',
        'lead_image_path',
        'screenshot_path',
        'screenshot_status',
        'screenshot_requested_at',
        'screenshot_at',
        'content_html',
        'content_text',
        'word_count',
        'reading_time',
        'language',
        'published_at',
        'status',
        'archived_at',
        'is_favourite',
        'favourited_at',
        'read_progress',
        'last_read_at',
        'source',
        'fetch_status',
        'fetch_error',
        'fetch_attempts',
        'fetched_at',
        'added_at',
        'note',
    ];

    protected $attributes = [
        'status' => 'unread',
        'source' => 'web',
        'fetch_status' => 'pending',
        'is_favourite' => false,
        'read_progress' => 0,
        'word_count' => 0,
        'reading_time' => 0,
        'fetch_attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'link_next_check_at' => 'datetime',
            'link_checked_at' => 'datetime',
            'link_broken_at' => 'datetime',
            'remind_on' => 'date',
            'reminder_emailed_at' => 'datetime',
            'ai_tags' => 'array',
            'status' => ItemStatus::class,
            'source' => ItemSource::class,
            'fetch_status' => FetchStatus::class,
            'is_favourite' => 'boolean',
            'read_progress' => 'float',
            'word_count' => 'integer',
            'reading_time' => 'integer',
            'fetch_attempts' => 'integer',
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
            'favourited_at' => 'datetime',
            'last_read_at' => 'datetime',
            'fetched_at' => 'datetime',
            'screenshot_requested_at' => 'datetime',
            'screenshot_at' => 'datetime',
            'added_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Item $item): void {
            $item->added_at ??= now();
        });

        // A reminder moved or removed has not been emailed.
        static::saving(function (Item $item): void {
            if ($item->isDirty('remind_on') && ! $item->isDirty('reminder_emailed_at')) {
                $item->reminder_emailed_at = null;
            }
        });

        // Stored images go when the item is removed for good, not when it is
        // trashed. Bulk removals therefore delete models one by one.
        static::forceDeleted(function (Item $item): void {
            Storage::disk(self::disk())->deleteDirectory($item->storageDirectory());
        });
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    /**
     * @return BelongsToMany<ReadingList, $this>
     */
    public function readingLists(): BelongsToMany
    {
        return $this->belongsToMany(ReadingList::class)->orderBy('name');
    }

    /**
     * @since 0.22.0
     *
     * @return HasMany<Highlight, $this>
     */
    public function highlights(): HasMany
    {
        return $this->hasMany(Highlight::class)->orderBy('id');
    }

    /**
     * Keep a passage. The same passage again is not stored twice; a note
     * given with it fills in a missing one, or replaces it when asked.
     *
     * @since 0.22.0
     *
     * @param  array<array-key, mixed>  $data  quote, prefix, suffix, note and created_at
     * @param  bool  $replaceNote  true for the reader's own notes, false for imported ones
     * @return Highlight|null null when there is no quote or the article is full
     */
    public function addHighlight(array $data, bool $replaceNote = false): ?Highlight
    {
        $text = fn (string $key, int $limit): string => is_string($data[$key] ?? null) ? mb_substr($data[$key], 0, $limit) : '';
        $quote = trim($text('quote', Highlight::MAX_QUOTE));
        $note = trim($text('note', Highlight::MAX_NOTE));

        if ($quote === '') {
            return null;
        }

        $anchor = ['quote' => $quote, 'prefix' => $text('prefix', Highlight::MAX_CONTEXT), 'suffix' => $text('suffix', Highlight::MAX_CONTEXT)];
        $highlight = $this->highlights()->where($anchor)->first();

        if ($highlight !== null) {
            if ($note !== '' && ($replaceNote || $highlight->note === null)) {
                $highlight->update(['note' => $note]);
            }

            return $highlight;
        }

        if ($this->highlights()->count() >= Highlight::MAX_PER_ITEM) {
            return null;
        }

        return $this->highlights()->create($anchor + [
            'note' => $note === '' ? null : $note,
            'created_at' => $data['created_at'] ?? now(),
        ]);
    }

    /**
     * A note with plain line endings and no surrounding space, at full length.
     *
     * @since 0.23.0
     */
    public static function noteText(?string $note): string
    {
        return trim(str_replace("\r\n", "\n", (string) $note));
    }

    /**
     * A note as it is stored: cut to MAX_NOTE, and null when empty. Check
     * typed text with noteRules() first, so none of it is cut.
     *
     * @since 0.23.0
     */
    public static function cleanNote(?string $note): ?string
    {
        $note = rtrim(mb_substr(self::noteText($note), 0, self::MAX_NOTE));

        return $note === '' ? null : $note;
    }

    /**
     * Validation for a typed note. Browsers send each line break as two
     * characters, so the length is counted after noteText().
     *
     * @since 0.23.0
     *
     * @return list<mixed>
     */
    public static function noteRules(): array
    {
        return ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && mb_strlen(self::noteText($value)) > self::MAX_NOTE) {
                $fail(__('A note can be at most :max characters.', ['max' => number_format(self::MAX_NOTE)]));
            }
        }];
    }

    /**
     * Stands for the note a form was opened on, to notice a change since.
     *
     * @since 0.23.0
     */
    public function noteHash(): string
    {
        return hash('sha256', (string) $this->note);
    }

    /**
     * The note while Notes is on: what may be downloaded or sent elsewhere.
     * A loop passes its own Features, which reads the switches once.
     *
     * @since 0.23.0
     */
    public function currentNote(?Features $features = null): ?string
    {
        return ($features ?? app(Features::class))->enabled(Feature::Notes) ? $this->note : null;
    }

    /**
     * Where this item's downloaded images live on the private disk.
     */
    public function storageDirectory(): string
    {
        return 'items/'.$this->id;
    }

    /**
     * The title to show: the extracted or given title, else the host.
     */
    public function displayTitle(): string
    {
        $title = trim((string) $this->title);

        if ($title !== '') {
            return $title;
        }

        $host = $this->host();
        $path = $this->hasNoPage() ? '' : rtrim((string) parse_url($this->resolved_url ?: $this->url, PHP_URL_PATH), '/');

        return $host !== '' ? mb_strimwidth($host.$path, 0, 100, '…') : $this->url;
    }

    /**
     * The host shown under the title, without a leading "www.".
     */
    public function host(): string
    {
        // Never show the reserved address standing in for one.
        if ($this->hasNoPage()) {
            return $this->isEmailArticle() ? 'Email' : 'PDF';
        }

        $host = (string) parse_url($this->resolved_url ?: $this->url, PHP_URL_HOST);

        return (string) preg_replace('/^www\./i', '', $host);
    }

    /**
     * Where the link is from: the site's own name, unless it gives an address for one.
     *
     * @since 0.28.0
     */
    public function sourceName(): string
    {
        $name = trim((string) $this->site_name);

        return $name === '' || preg_match('#^(https?://|www\.)#i', $name) === 1 ? $this->host() : $name;
    }

    /**
     * The fetch error in plain words; the recorded message keeps the detail.
     *
     * @since 0.28.0
     */
    public function fetchProblem(): ?string
    {
        $error = (string) $this->fetch_error;

        if ($error === '') {
            return null;
        }

        return match (true) {
            str_contains($error, 'cURL error 6:') => __('The site’s address could not be found.'),
            str_contains($error, 'cURL error 28:') => __('The site took too long to answer.'),
            str_contains($error, 'cURL error 60:'), str_contains($error, 'cURL error 35:') => __('The site’s security certificate could not be verified.'),
            str_contains($error, 'cURL error 52:') => __('The site closed the connection without sending anything.'),
            str_contains($error, 'cURL error') => __('The site could not be reached.'),
            default => $error,
        };
    }

    /**
     * The link to the original page.
     */
    public function originalUrl(): ?string
    {
        // A reserved address is never shown or linked to.
        return $this->hasNoPage() ? null : ($this->resolved_url ?: $this->url);
    }

    /**
     * Whether this article came from an email and has no web page behind it.
     *
     * @since 0.22.0
     */
    public function isEmailArticle(): bool
    {
        return parse_url((string) $this->url, PHP_URL_HOST) === self::EMAIL_HOST;
    }

    /**
     * Whether there is no web page behind it: nothing to fetch, link to or copy.
     *
     * @since 0.22.0
     */
    public function hasNoPage(): bool
    {
        return $this->isEmailArticle() || parse_url((string) $this->url, PHP_URL_HOST) === self::PDF_HOST;
    }

    /**
     * An uploaded PDF restored from an export, which carries no files. Needs
     * the whole model: list queries leave pdf_bytes out.
     *
     * @since 0.23.0
     */
    public function isMissingPdf(): bool
    {
        return $this->hasNoPage() && ! $this->isEmailArticle() && (int) $this->pdf_bytes === 0;
    }

    public function isArchived(): bool
    {
        return $this->status === ItemStatus::Archived;
    }

    /**
     * Whether a readable copy is stored. Independent of the latest fetch:
     * a failed refresh keeps the last good copy readable.
     */
    public function hasArticle(): bool
    {
        return trim((string) $this->content_html) !== '';
    }

    /**
     * A copy is stored but the latest attempt to refresh it failed.
     */
    public function refreshFailed(): bool
    {
        return $this->fetch_status === FetchStatus::Failed && $this->hasArticle();
    }

    public function archive(): void
    {
        $this->forceFill([
            'status' => ItemStatus::Archived,
            'archived_at' => now(),
        ])->save();
    }

    public function unarchive(): void
    {
        $this->forceFill([
            'status' => ItemStatus::Unread,
            'archived_at' => null,
        ])->save();
    }

    public function setFavourite(bool $favourite): void
    {
        $this->forceFill([
            'is_favourite' => $favourite,
            'favourited_at' => $favourite ? now() : null,
        ])->save();
    }

    /**
     * The names in a list that are not already tags of this item.
     *
     * @since 0.23.3
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public function withoutOwnTags(array $names): array
    {
        $own = $this->tags->pluck('slug')->all();

        return array_values(array_filter($names, fn (string $name): bool => ! in_array(Tag::slugFor($name), $own, true)));
    }

    /**
     * Add tags by name, creating any that don't exist yet. Existing tags on
     * the item are kept.
     *
     * @param  iterable<string>  $names
     */
    public function attachTagNames(iterable $names): void
    {
        $ids = Tag::idsForNames($names);

        if ($ids !== []) {
            $this->tags()->syncWithoutDetaching($ids);
        }
    }

    /**
     * Replace the item's tags with exactly these names.
     *
     * @param  iterable<string>  $names
     */
    public function syncTagNames(iterable $names): void
    {
        $this->tags()->sync(Tag::idsForNames($names));
    }

    /**
     * Select everything but the article bodies.
     *
     * @param  Builder<Item>  $query
     */
    public function scopeWithoutBodies(Builder $query): void
    {
        $query->select(array_map(fn (string $column): string => 'items.'.$column, self::LIST_COLUMNS));
    }

    /**
     * @param  Builder<Item>  $query
     */
    public function scopeUnread(Builder $query): void
    {
        $query->where('status', ItemStatus::Unread->value);
    }

    /**
     * @param  Builder<Item>  $query
     */
    public function scopeArchived(Builder $query): void
    {
        $query->where('status', ItemStatus::Archived->value);
    }

    /**
     * @param  Builder<Item>  $query
     */
    public function scopeFavourites(Builder $query): void
    {
        $query->where('is_favourite', true);
    }

    /**
     * Items with highlights or, while Notes is on, a note.
     *
     * @since 0.23.0
     *
     * @param  Builder<Item>  $query
     */
    public function scopeAnnotated(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->has('highlights');

            if (app(Features::class)->enabled(Feature::Notes)) {
                $query->orWhereNotNull('items.note');
            }
        });
    }

    /**
     * Links whose reminder day has come, the Trash excepted. The + stops
     * SQLite preferring the deleted_at index over the one on the date.
     *
     * @since 0.23.0
     *
     * @return Builder<Item>
     */
    public static function dueReminders(): Builder
    {
        return static::withTrashed()->whereRaw('items.remind_on < ? and +items.deleted_at is null', [DisplayDate::today()->addDay()->toDateTimeString()]);
    }

    /**
     * Links found broken, the Trash excepted.
     *
     * @since 0.23.0
     *
     * @return Builder<Item>
     */
    public static function brokenLinks(): Builder
    {
        // A range, not "is not null", so SQLite uses the index.
        return static::withTrashed()->whereRaw('items.link_broken_at > ? and +items.deleted_at is null', ['']);
    }

    /**
     * Items with a web page behind them: not emails or uploaded files.
     *
     * @since 0.22.0
     *
     * @param  Builder<Item>  $query
     */
    public function scopeLinked(Builder $query): void
    {
        foreach ([self::EMAIL_HOST, self::PDF_HOST] as $host) {
            $query->where($query->qualifyColumn('url'), 'not like', 'https://'.$host.'/%');
        }
    }

    /**
     * @param  Builder<Item>  $query
     */
    public function scopeTagged(Builder $query, Tag $tag): void
    {
        $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($tag->getKey()));
    }

    /**
     * Restrict to items matching a search, ranked by relevance (title hits
     * count most, then the site name and notes, then the body). Words match
     * the text or a tag's name; #tag and -#tag ask for or leave out one tag.
     * The link's note is not searched while Notes is off; highlight notes are.
     *
     * @param  Builder<Item>  $query
     */
    public function scopeSearch(Builder $query, string $term, bool $orderByRelevance = true): void
    {
        ['words' => $words, 'with' => $with, 'without' => $without] = self::parseSearch($term);

        foreach ($with as $slug) {
            $query->whereHas('tags', fn (Builder $tags) => $tags->where('slug', $slug));
        }

        if ($without !== []) {
            $query->whereDoesntHave('tags', fn (Builder $tags) => $tags->whereIn('slug', $without));
        }

        $match = self::ftsQuery($words);

        if ($match === null) {
            if ($with === [] && $without === []) {
                $query->whereRaw('0 = 1');
            } elseif ($orderByRelevance) {
                $query->sorted(null);
            }

            return;
        }

        if (! app(Features::class)->enabled(Feature::Notes)) {
            $match = '{title site_name content_text highlight_notes} : ( '.$match.' )';
        }

        $text = DB::table('items_fts')
            ->selectRaw('rowid AS item_id, bm25(items_fts, 10.0, 5.0, 1.0, 5.0, 5.0) AS search_rank')
            ->whereRaw('items_fts MATCH ?', [$match]);

        // bm25 ranks are negative, so 0 puts links found only by their tag after the rest.
        $tagged = DB::table('item_tag')
            ->join('tags', 'tags.id', '=', 'item_tag.tag_id')
            ->selectRaw('item_tag.item_id, 0 AS search_rank');

        foreach (self::searchWords($words) as $word) {
            $like = addcslashes(mb_strtolower($word), '%_\\');
            $tagged->whereRaw("(tags.slug like ? escape '\\' or tags.slug like ? escape '\\')", [$like.'%', '%-'.$like.'%']);
        }

        $matches = DB::query()->fromSub($text->unionAll($tagged), 'found')
            ->selectRaw('item_id AS found_id, min(search_rank) AS found_rank')
            ->groupBy('item_id');

        // Keep any column list the caller chose (withoutBodies()); otherwise
        // select the item's own columns, not the join's.
        if ($query->getQuery()->columns === null) {
            $query->select('items.*');
        }

        $query->joinSub($matches, 'matches', 'matches.found_id', '=', 'items.id');

        if ($orderByRelevance) {
            $query->orderBy('matches.found_rank')->orderByDesc('items.added_at')->orderByDesc('items.id');
        }
    }

    /** The most links one bulk action takes, so its Undo form stays under PHP's input limit. */
    public const MAX_BULK = 900;

    /**
     * The links a list's query matches, across its pages, for "select all".
     *
     * @since 0.32.0
     *
     * @param  Builder<Item>  $query
     * @return list<string>
     */
    public static function selectableIds(Builder $query): array
    {
        return (clone $query)->limit(self::MAX_BULK)->pluck('items.id')->map(fn ($id): string => (string) $id)->all();
    }

    /**
     * A search with its unknown words swapped for close ones the library
     * holds, or null when there is nothing to change.
     *
     * @since 0.32.0
     */
    public static function correctSearch(string $term): ?string
    {
        $words = self::parseSearch($term)['words'];
        $corrected = $term;

        DB::statement("create virtual table if not exists temp.items_terms using fts5vocab('main', 'items_fts', 'row')");

        foreach (self::searchWords($words) as $word) {
            $lower = mb_strtolower($word);

            if (preg_match('/^[a-z]{4,32}$/', $lower) !== 1 || DB::table('items_terms')->where('term', '>=', $lower)->where('term', '<', $lower.'{')->exists()) {
                continue;
            }

            $most = strlen($lower) < 7 ? 1 : 2;
            $best = null;
            $bestScore = [$most + 1, 0];

            // Only words with the same first letter, which keeps a large library quick.
            $candidates = DB::table('items_terms')
                ->where('term', '>=', $lower[0])->where('term', '<', chr(ord($lower[0]) + 1))
                ->whereRaw('length(term) between ? and ?', [strlen($lower) - $most, strlen($lower) + $most])
                ->select(['term', 'doc'])->cursor();

            foreach ($candidates as $candidate) {
                $distance = levenshtein($lower, (string) $candidate->term);

                if ($distance < $bestScore[0] || ($distance === $bestScore[0] && $candidate->doc > $bestScore[1])) {
                    $bestScore = [$distance, $candidate->doc];
                    $best = (string) $candidate->term;
                }
            }

            if ($best !== null) {
                $corrected = (string) preg_replace('/(?<![\pL\pN#])'.preg_quote($word, '/').'(?![\pL\pN])/u', $best, $corrected);
            }
        }

        return $corrected === $term ? null : $corrected;
    }

    /**
     * The passage of each link's text that matched, with the words marked.
     *
     * @since 0.28.0
     *
     * @param  list<int>  $ids
     * @return array<int, HtmlString>
     */
    public static function searchSnippets(string $term, array $ids): array
    {
        $match = self::ftsQuery(self::parseSearch($term)['words']);

        if ($match === null || $ids === []) {
            return [];
        }

        $notes = app(Features::class)->enabled(Feature::Notes);

        if (! $notes) {
            $match = '{title site_name content_text highlight_notes} : ( '.$match.' )';
        }

        // -1 lets SQLite pick the column that matched, notes included.
        $rows = DB::table('items_fts')
            ->selectRaw("rowid AS item_id, snippet(items_fts, -1, char(2), char(3), '…', 20) AS passage")
            ->whereRaw('items_fts MATCH ?', [$match])
            ->whereIn('rowid', $ids)
            ->get();

        $snippets = [];

        foreach ($rows as $row) {
            if (str_contains((string) $row->passage, "\x02")) {
                $snippets[(int) $row->item_id] = new HtmlString(str_replace(["\x02", "\x03"], ['<mark>', '</mark>'], e($row->passage)));
            }
        }

        return $snippets;
    }

    /**
     * @param  Builder<Item>  $query
     */
    public function scopeSorted(Builder $query, ?string $sort): void
    {
        if ($sort === 'oldest') {
            $query->orderBy('items.added_at')->orderBy('items.id');
        } elseif ($sort === 'longest') {
            $query->orderByDesc('items.word_count')->orderByDesc('items.id');
        } else {
            $query->orderByDesc('items.added_at')->orderByDesc('items.id');
        }
    }

    /**
     * Split a search into its plain words and the tags it asks for or leaves
     * out: #recipes, #"slow reads" or #slow-reads, and -#work.
     *
     * @since 0.24.0
     *
     * @return array{words: string, with: list<string>, without: list<string>}
     */
    public static function parseSearch(string $term): array
    {
        $with = $without = [];

        $words = preg_replace_callback('/(?<!\S)(-?)#(?:"([^"]+)"|([^\s"]+))/u', static function (array $found) use (&$with, &$without): string {
            $slug = Tag::slugFor($found[3] ?? $found[2]);

            if ($slug !== '' && count($with) + count($without) < self::SEARCH_TERMS) {
                $found[1] === '-' ? $without[] = $slug : $with[] = $slug;
            }

            return ' ';
        }, $term) ?? '';

        return ['words' => trim($words), 'with' => array_values(array_unique($with)), 'without' => array_values(array_unique($without))];
    }

    /**
     * The words of a search, without quotes.
     *
     * @since 0.24.0
     *
     * @return list<string>
     */
    private static function searchWords(string $term): array
    {
        $words = preg_split('/\s+/u', trim(str_replace(['"', "\0"], ' ', $term)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($words, 0, self::SEARCH_TERMS);
    }

    /**
     * Turn free text into a safe FTS5 query: every word becomes a quoted
     * prefix term, so FTS operators and stray quotes in the input can never
     * produce a syntax error. Words are ANDed together.
     */
    public static function ftsQuery(string $term): ?string
    {
        $terms = array_map(static fn (string $word): string => '"'.$word.'"*', self::searchWords($term));

        return $terms === [] ? null : implode(' ', $terms);
    }
}
