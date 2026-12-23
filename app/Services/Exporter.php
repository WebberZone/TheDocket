<?php

namespace App\Services;

use App\Models\Feed;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Rule;
use App\Models\SavedView;
use App\Models\Tag;
use App\Services\Export\Preferences;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
use RuntimeException;

/**
 * Writes the two export formats to a stream:
 *
 *  - CSV in the shape of Pocket's export (title, url, time_added, tags,
 *    status), so it goes back into Docket, Pocket-compatible tools, or a
 *    spreadsheet;
 *  - Docket's JSON (version 2): links, lists, tags, rules, saved views, feeds
 *    and preferences, and with everything also the article text and HTML.
 */
class Exporter
{
    public const CSV_COLUMNS = ['title', 'url', 'time_added', 'tags', 'status'];

    /** Ends what opening() began. */
    public const CLOSING = "\n]}\n";

    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * Pocket's CSV. Lossless by default, so it imports back exactly. With
     * $forSpreadsheets, any cell a spreadsheet would run as a formula gets
     * a leading apostrophe: titles and tags come from other people's web
     * pages, and "=HYPERLINK(...)" in a title is someone else's formula.
     *
     * @param  resource  $handle
     */
    public function writeCsv($handle, bool $forSpreadsheets = false): void
    {
        fputcsv($handle, self::CSV_COLUMNS, ',', '"', '');

        foreach ($this->items(withBodies: false) as $item) {
            // A list of links: an email or uploaded file has none.
            if ($item->hasNoPage()) {
                continue;
            }

            $row = [
                $item->title ?? '',
                $item->url,
                (string) ($item->added_at?->getTimestamp() ?? ''),
                $item->tags->pluck('name')->implode('|'),
                $item->status->pocketName(),
            ];

            fputcsv($handle, $forSpreadsheets ? array_map(self::spreadsheetSafe(...), $row) : $row, ',', '"', '');
        }
    }

    /**
     * Neutralize a cell a spreadsheet would treat as a formula: one starting
     * with = + - or @, including after leading whitespace or control
     * characters, or starting with a tab or carriage return.
     */
    public static function spreadsheetSafe(string $value): string
    {
        return preg_match('/^[\s\x00-\x1f]*[=+\-@]|^[\t\r]/u', $value) === 1 ? "'".$value : $value;
    }

    /**
     * Docket's own format, written one item at a time from small batches, so a
     * large library never has to fit in memory. Links only leaves out article
     * text, highlights and anything with no web address.
     *
     * @param  resource  $handle
     *
     * @throws RuntimeException when not everything can be written
     */
    public function writeJson($handle, bool $everything = true): void
    {
        $this->put($handle, $this->opening($everything));
        $first = true;

        foreach ($this->items(withBodies: $everything) as $item) {
            if (! $everything && $item->hasNoPage()) {
                continue;
            }

            $this->put($handle, $this->line($everything ? $this->itemToArray($item) : $this->linkToArray($item), $first));
            $first = false;
        }

        $this->put($handle, self::CLOSING);
    }

    /**
     * Everything before the first item: the header and the other sections.
     *
     * @since 0.23.0
     */
    public function opening(bool $everything): string
    {
        $head = '{"format":"docket","version":2,"kind":"'.($everything ? 'everything' : 'links').'","exported_at":'.json_encode(now()->toIso8601String());
        $names = ReadingList::query()->pluck('name', 'id');
        $tagNames = Tag::query()->pluck('name', 'id');
        $sections = [
            'lists' => $names->sort()->values()->map(fn (string $name): array => ['name' => $name]),
            'tags' => $tagNames->sort()->values()->map(fn (string $name): array => ['name' => $name]),
            'rules' => Rule::query()->orderBy('id')->get()->map(fn (Rule $rule): array => [
                'field' => $rule->field,
                'value' => $rule->value,
                'tag' => $rule->tag,
                'list' => $names[$rule->reading_list_id] ?? null,
            ]),
            'views' => SavedView::query()->orderBy('name')->get()->map(fn (SavedView $view): array => [
                'name' => $view->name,
                'sort' => $view->sort,
                'state' => $view->filters['state'] ?? 'inbox',
                'max_reading_time' => $view->filters['max_reading_time'] ?? null,
                'source' => $view->filters['source'] ?? null,
                'q' => $view->filters['q'] ?? '',
                'list' => $names[$view->filters['list_id'] ?? 0] ?? null,
                'tags' => array_values(array_filter(array_map(fn (int $id): ?string => $tagNames[$id] ?? null, $view->filters['tag_ids'] ?? []))),
            ]),
            'feeds' => Feed::query()->orderBy('id')->get()->map(fn (Feed $feed): array => ['url' => $feed->url, 'title' => $feed->title]),
            'preferences' => collect(app(Preferences::class)->export()),
        ];

        foreach ($sections as $key => $entries) {
            $head .= ',"'.$key.'":['.$entries->map(fn (array $entry): string => (string) json_encode($entry, self::FLAGS))->implode(",\n").']';
        }

        return $head.',"items":[';
    }

    /**
     * One item as it sits in the items array.
     *
     * @since 0.23.0
     *
     * @param  array<string, mixed>  $item
     */
    public function line(array $item, bool $first): string
    {
        return ($first ? "\n" : ",\n").json_encode($item, self::FLAGS);
    }

    /**
     * What a link carries without its article.
     *
     * @since 0.23.0
     *
     * @return array<string, mixed>
     */
    public function linkToArray(Item $item): array
    {
        $date = fn (?Carbon $value): ?string => $value?->toIso8601String();

        return [
            'url' => $item->url,
            'title' => $item->title,
            'tags' => $item->tags->map(fn (Tag $tag): string => $tag->name)->values()->all(),
            'lists' => $item->readingLists->pluck('name')->values()->all(),
            'status' => $item->status->value,
            'is_favourite' => $item->is_favourite,
            'read_progress' => $item->read_progress,
            'published_at' => $date($item->published_at),
            'added_at' => $date($item->added_at),
            'archived_at' => $date($item->archived_at),
            'favourited_at' => $date($item->favourited_at),
            'last_read_at' => $date($item->last_read_at),
            'remind_on' => $item->remind_on?->toDateString(),
        ];
    }

    /**
     * The names of the files kept with an item: images, PDF and page copy.
     * Thumbnails are left out, as they can be made again.
     *
     * @since 0.23.0
     *
     * @return list<string>
     */
    public function files(Item $item): array
    {
        $names = array_map(basename(...), Storage::disk(Item::disk())->files($item->storageDirectory()));
        $names = array_values(array_filter($names, fn (string $name): bool => preg_match('/^(?:'.ImageLocaliser::FILENAME_PATTERN.'|document\.pdf|page\.html\.gz)$/D', $name) === 1));
        sort($names);

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    public function itemToArray(Item $item): array
    {
        $date = fn (?Carbon $value): ?string => $value?->toIso8601String();
        $placeholder = $item->hasNoPage();

        return [
            'id' => $item->id,
            'url' => $placeholder ? null : $item->url,
            'normalized_url' => $placeholder ? null : $item->normalized_url,
            // Tells one email or upload from another, in place of an address.
            'placeholder_id' => $placeholder ? basename((string) parse_url($item->url, PHP_URL_PATH)) : null,
            'placeholder' => $placeholder ? ($item->isEmailArticle() ? 'email' : 'pdf') : null,
            'resolved_url' => $item->resolved_url,
            'title' => $item->title,
            'author' => $item->author,
            'site_name' => $item->site_name,
            'excerpt' => $item->excerpt,
            'lead_image_url' => $item->lead_image_url,
            'language' => $item->language,
            'published_at' => $date($item->published_at),
            'status' => $item->status->value,
            'is_favourite' => $item->is_favourite,
            'tags' => $item->tags->map(fn (Tag $tag): string => $tag->name)->values()->all(),
            'lists' => $item->readingLists->pluck('name')->values()->all(),
            'highlights' => $item->highlights->map(fn (Highlight $highlight): array => [
                'quote' => $highlight->quote,
                'prefix' => $highlight->prefix,
                'suffix' => $highlight->suffix,
                'note' => $highlight->note,
                'created_at' => $date($highlight->created_at),
            ])->values()->all(),
            'word_count' => $item->word_count,
            'reading_time' => $item->reading_time,
            'read_progress' => $item->read_progress,
            'source' => $item->source->value,
            'fetch_status' => $item->fetch_status->value,
            'fetch_error' => $item->fetch_error,
            'added_at' => $date($item->added_at),
            'archived_at' => $date($item->archived_at),
            'favourited_at' => $date($item->favourited_at),
            'last_read_at' => $date($item->last_read_at),
            'fetched_at' => $date($item->fetched_at),
            'remind_on' => $item->remind_on?->toDateString(),
            'lead_image_path' => $item->lead_image_path,
            'screenshot_path' => $item->screenshot_path,
            'screenshot_at' => $date($item->screenshot_at),
            'page_copy_at' => $item->page_copy_at === null ? null : Carbon::parse($item->page_copy_at)->toIso8601String(),
            'text_from_pdf' => $item->pdf_text_hash !== null && $item->pdf_text_hash === $item->pdf_hash,
            'pdf_text_note' => $item->pdf_text_note,
            'ai_summary' => $item->ai_summary,
            'ai_summary_hash' => $item->ai_summary_hash,
            'ai_tags' => $item->ai_tags,
            'ai_tags_hash' => $item->ai_tags_hash,
            'content_text' => $item->content_text,
            'content_html' => $item->content_html,
        ];
    }

    /**
     * @param  resource  $handle
     */
    private function put($handle, string $text): void
    {
        if (@fwrite($handle, $text) !== strlen($text)) {
            throw new RuntimeException('Docket could not write the whole export: the server may be out of disk space.');
        }
    }

    /**
     * Every item in ID order, fetched in small keyset batches (stable even
     * if items change mid-export). The CSV needs no article bodies; the
     * JSON does, so its batches are smaller.
     *
     * @return LazyCollection<int, Item>
     */
    protected function items(bool $withBodies): LazyCollection
    {
        return Item::query()
            ->when(! $withBodies, fn ($query) => $query->withoutBodies())
            ->with($withBodies ? ['tags', 'readingLists', 'highlights'] : ['tags'])
            ->lazyById($withBodies ? 25 : 500, 'items.id', 'id');
    }
}
