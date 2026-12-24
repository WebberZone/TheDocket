<?php

namespace App\Services;

use App\Enums\Feature;
use App\Enums\ItemSource;
use App\Enums\ItemStatus;
use App\Exceptions\InvalidUrlException;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Rule;
use App\Models\Tag;
use App\Services\Email\EmailArticle;
use App\Services\Import\ImportRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Imports Pocket's export CSV (title, url, time_added, tags, status, plus
 * any extra columns such as "cursor", matched by header name).
 *
 * The original added date, tags and unread/archive status are kept.
 * Re-running the same file is safe: links already in Docket are matched on
 * their normalized URL and only gain any missing tags; nothing is
 * duplicated, re-dated or re-queued. New items are queued for extraction
 * spaced apart (config docket.import.spacing_seconds) so a few thousand
 * links are fetched gently.
 */
class PocketImporter
{
    /**
     * Rows written per transaction.
     */
    protected const CHUNK = 250;

    /**
     * Longest header line read, in bytes.
     */
    public const MAX_HEADER_BYTES = 8192;

    public function __construct(protected UrlNormaliser $normaliser) {}

    /**
     * Import a whole file in one go (the docket:import-pocket command).
     *
     * @throws RuntimeException when the file is unreadable or has no url column
     */
    public function import(string $path): ImportResult
    {
        [$columns, $offset] = $this->header($path);
        $result = new ImportResult();

        $this->importRows($path, $offset, $columns, $result);

        return $result;
    }

    /**
     * Read and check the header row.
     *
     * @return array{0: array<string, int>, 1: int} the column map, and the
     *                                              byte offset of the first row
     *
     * @throws RuntimeException when the file is unreadable or has no url column
     */
    public function header(string $path): array
    {
        $handle = $this->open($path);

        try {
            return [$this->readHeader($handle), (int) ftell($handle)];
        } finally {
            fclose($handle);
        }
    }

    /**
     * Read and check the header row from an open stream (a file, or an
     * entry inside Pocket's ZIP).
     *
     * @param  resource  $handle
     * @return array<string, int> header name => column position
     *
     * @throws RuntimeException when there is no url column
     */
    public function readHeader($handle): array
    {
        // A header line is a handful of short column names. Reading at most
        // MAX_HEADER_BYTES keeps a file whose "first line" runs on for
        // megabytes from being read into memory to find out.
        $line = fgets($handle, self::MAX_HEADER_BYTES + 1);

        if (is_string($line) && strlen($line) >= self::MAX_HEADER_BYTES && ! str_ends_with($line, "\n")) {
            throw new RuntimeException('That file\'s first line is too long to be a Pocket export header.');
        }

        $columns = $this->columns(is_string($line) ? str_getcsv(rtrim($line, "\r\n"), ',', '"', '') : []);

        if (! isset($columns['url'])) {
            throw new RuntimeException('That file has no "url" column. Upload the CSV from Pocket\'s export (title, url, time_added, tags, status).');
        }

        return $columns;
    }

    /**
     * Import rows from a byte offset, adding to $result, a chunk at a time.
     * With a deadline (a microtime), it stops at the first chunk boundary
     * past it, so a queued import can carry on in a fresh job.
     *
     * $fetchConnection overrides the queue the fetches go on: a browser
     * import on the sync queue puts them on the database queue, because a
     * sync "queued" fetch runs there and then, and a chunk of them would
     * blow through a slice's time.
     *
     * @param  array<string, int>  $columns  from header()
     * @return int|null the offset to resume from, or null once the file is done
     *
     * @throws RuntimeException when the file is unreadable
     */
    public function importRows(string $path, int $offset, array $columns, ImportResult $result, ?float $deadline = null, ?string $fetchConnection = null): ?int
    {
        $handle = $this->open($path);

        try {
            fseek($handle, $offset);

            $spacing = max(0, (int) settings('import.spacing_seconds'));
            $connection = $fetchConnection ?? (string) config('queue.default');
            $seen = [];
            $chunk = [];

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }

                $chunk[] = $row;

                if (count($chunk) >= self::CHUNK) {
                    $this->importChunk($chunk, $columns, $result, $seen, $spacing, $connection);
                    $chunk = [];

                    if ($deadline !== null && microtime(true) >= $deadline) {
                        $next = (int) ftell($handle);

                        return fgetcsv($handle, null, ',', '"', '') === false ? null : $next;
                    }
                }
            }

            if ($chunk !== []) {
                $this->importChunk($chunk, $columns, $result, $seen, $spacing, $connection);
            }

            return null;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return resource
     */
    protected function open(string $path)
    {
        $handle = is_readable($path) ? fopen($path, 'r') : false;

        if ($handle === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        return $handle;
    }

    /**
     * @param  list<array<int, string|null>>  $rows
     * @param  array<string, int>  $columns
     * @param  array<string, int>  $seen
     * @param  int  $spacing  seconds between queued fetches
     * @param  string  $connection  the queue connection fetches go on
     */
    protected function importChunk(array $rows, array $columns, ImportResult $result, array &$seen, int $spacing, string $connection): void
    {
        // On the database queue the fetch job is written in the same
        // transaction as its link, so a process killed part-way leaves both
        // or neither: never a saved link that nothing will fetch. Any other
        // queue is only told after the commit, so the sync queue never
        // fetches inside the transaction.
        $atomic = $this->queueSharesDatabase($connection);

        /** @var list<Item> $created */
        $created = DB::transaction(function () use ($rows, $columns, $result, &$seen, $atomic, $spacing, $connection): array {
            $created = [];
            $remaining = app(Usage::class)->itemsRemaining();
            $rules = Rule::query()->get();

            foreach ($rows as $row) {
                $value = fn (string $column): string => trim((string) ($row[$columns[$column] ?? -1] ?? ''));

                try {
                    $url = $this->normaliser->clean($value('url'));
                    $normalised = $this->normaliser->normalise($url);
                } catch (InvalidUrlException) {
                    $result->invalid++;
                    $result->highlightsInvalid += $this->countHighlights($value('docket_highlights'));

                    continue;
                }

                $tags = Tag::parseList(explode('|', $value('tags')));

                // Listed twice in the same file, or already in Docket: only
                // the tags are merged, so a re-run converges on the same state.
                // A link in the Trash counts as present and stays there.
                $existing = isset($seen[$normalised])
                    ? Item::withTrashed()->find($seen[$normalised])
                    : Item::withTrashed()->where('normalized_url', $normalised)->first();

                if ($existing !== null) {
                    $existing->attachTagNames($tags);
                    $existing->readingLists()->syncWithoutDetaching($this->listIds($value('docket_lists')));
                    $this->addHighlights($existing, $value('docket_highlights'), $result);
                    $this->addNote($existing, $value('docket_note'), $result);
                    $seen[$normalised] = $existing->id;
                    $result->existing++;

                    continue;
                }

                if ($remaining === 0) {
                    $result->limited++;
                    $result->highlightsLimited += $this->countHighlights($value('docket_highlights'));

                    continue;
                }

                $added = $this->timestamp($value('time_added'));
                $status = ItemStatus::fromPocket($value('status'));
                $title = $value('title');

                $email = $this->emailArticle($url, $value('docket_email'));

                $item = Item::query()->create(array_merge([
                    'url' => $url,
                    'normalized_url' => $normalised,
                    // Pocket uses the URL as the title for links it never
                    // managed to parse; leave those for the extractor.
                    'title' => $title !== '' && $title !== $url ? mb_substr($title, 0, 1000) : null,
                    'source' => $value('docket_format') === '' ? ItemSource::Pocket : ItemSource::Import,
                    'status' => $status,
                    'archived_at' => $status === ItemStatus::Archived ? $this->timestamp($value('docket_archived_at'), $added) : null,
                    'added_at' => $added,
                    'is_favourite' => $value('docket_favourite') === '1',
                    'favourited_at' => $value('docket_favourite') === '1' ? $this->timestamp($value('docket_favourited_at'), $added) : null,
                    'read_progress' => (float) $value('docket_progress'),
                    'last_read_at' => $value('docket_last_read_at') === '' ? null : $this->timestamp($value('docket_last_read_at')),
                ], $email));

                $item->attachTagNames($tags);
                $item->readingLists()->syncWithoutDetaching($this->listIds($value('docket_lists')));
                $this->addHighlights($item, $value('docket_highlights'), $result);
                $this->addNote($item, $value('docket_note'), $result);
                app(Rules::class)->apply($item, Rule::FIELDS, $rules);
                $seen[$normalised] = $item->id;
                $result->created++;
                $remaining = $remaining === null ? null : $remaining - 1;

                if ($email !== []) {
                    continue;
                }

                if ($atomic) {
                    $this->queueFetch($item, $result, $spacing, $connection);
                } else {
                    $created[] = $item;
                }
            }

            return $created;
        });

        foreach ($created as $item) {
            $this->queueFetch($item, $result, $spacing, $connection);
        }
    }

    /**
     * The columns of an article that came by email, sanitized again. Only the
     * reserved email address gets them: any other link is fetched.
     *
     * @since 0.22.0
     *
     * @return array<string, mixed>
     */
    protected function emailArticle(string $url, string $json): array
    {
        $data = $json === '' ? null : json_decode($json, true);

        if (! is_array($data) || ! is_string($data['html'] ?? null) || parse_url($url, PHP_URL_HOST) !== Item::EMAIL_HOST) {
            return [];
        }

        $article = app(EmailArticle::class);
        $siteName = is_string($data['site_name'] ?? null) ? $data['site_name'] : '';

        return $article->fields($article->clean($data['html'])) + ['site_name' => mb_substr($siteName, 0, 200) ?: null];
    }

    /**
     * The note carried in a converted row; a link's own note is never replaced.
     *
     * @since 0.23.0
     */
    protected function addNote(Item $item, string $note, ImportResult $result): void
    {
        $note = Item::cleanNote($note);

        if ($note === null || $item->note !== null) {
            return;
        }

        if (! app(Features::class)->available(Feature::Notes)) {
            $result->leaveOut(Feature::Notes);

            return;
        }

        $item->forceFill(['note' => $note])->save();
    }

    /**
     * How many highlights a converted row carries.
     *
     * @since 0.22.0
     */
    protected function countHighlights(string $json): int
    {
        $highlights = $json === '' ? [] : json_decode($json, true);

        return is_array($highlights) ? count(array_filter($highlights, 'is_array')) : 0;
    }

    /**
     * The highlights carried in a converted row; ones already there are left.
     *
     * @since 0.22.0
     */
    protected function addHighlights(Item $item, string $json, ImportResult $result): void
    {
        $highlights = $json === '' ? [] : json_decode($json, true);

        foreach (is_array($highlights) ? $highlights : [] as $highlight) {
            if (! is_array($highlight)) {
                continue;
            }

            if (isset($highlight['created_at'])) {
                $seconds = ImportRows::timestamp($highlight['created_at']);
                $highlight['created_at'] = $seconds === '' ? null : Carbon::createFromTimestamp((int) $seconds);
            }

            // Refused with a quote to keep: the article is full.
            if ($item->addHighlight($highlight) === null && is_string($highlight['quote'] ?? null) && trim($highlight['quote']) !== '') {
                $result->highlightsCapped++;
            }
        }
    }

    /**
     * The reading lists named in a converted row, made if need be.
     *
     * @since 0.22.0
     *
     * @return list<int>
     */
    protected function listIds(string $json): array
    {
        $names = $json === '' ? [] : json_decode($json, true);
        $ids = [];

        foreach (is_array($names) ? $names : [] as $name) {
            $name = is_string($name) ? mb_substr(trim($name), 0, 100) : '';

            if ($name !== '') {
                $ids[] = ReadingList::query()->firstOrCreate(['name' => $name])->id;
            }
        }

        return $ids;
    }

    public function queueFetch(Item $item, ImportResult $result, int $spacing, string $connection): void
    {
        FetchItemContent::dispatch($item)
            ->onConnection($connection)
            ->delay(now()->addSeconds($result->queued * $spacing));
        $result->queued++;
    }

    /**
     * Whether queued jobs are rows in the application's own database.
     */
    public function queueSharesDatabase(string $connection): bool
    {
        return config("queue.connections.{$connection}.driver") === 'database'
            && (config("queue.connections.{$connection}.connection") ?? config('database.default')) === config('database.default');
    }

    /**
     * Map header names to column positions, ignoring case, whitespace and
     * a UTF-8 byte-order mark.
     *
     * @param  array<int, string|null>  $header
     * @return array<string, int>
     */
    protected function columns(array $header): array
    {
        $columns = [];

        foreach ($header as $index => $name) {
            $name = strtolower(trim(str_replace("\u{FEFF}", '', (string) $name)));

            if ($name !== '') {
                $columns[$name] ??= $index;
            }
        }

        return $columns;
    }

    protected function timestamp(string $value, ?Carbon $otherwise = null): Carbon
    {
        if (ctype_digit($value) && (int) $value > 0) {
            return Carbon::createFromTimestamp((int) $value);
        }

        return $otherwise ?? now();
    }
}
