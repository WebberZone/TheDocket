<?php

namespace App\Services;

use App\Enums\ItemSource;
use App\Enums\ItemStatus;
use App\Exceptions\InvalidUrlException;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\Tag;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Imports Pocket's export CSV (title, url, time_added, tags, status, plus
 * any extra columns such as "cursor", matched by header name).
 *
 * The original added date, tags and unread/archive status are kept.
 * Re-running the same file is safe: links already in Docket are matched on
 * their normalised URL and only gain any missing tags; nothing is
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
            $columns = $this->columns(fgetcsv($handle, null, ',', '"', '') ?: []);

            if (! isset($columns['url'])) {
                throw new RuntimeException('That file has no "url" column. Upload the CSV from Pocket\'s export (title, url, time_added, tags, status).');
            }

            return [$columns, (int) ftell($handle)];
        } finally {
            fclose($handle);
        }
    }

    /**
     * Import rows from a byte offset, adding to $result, a chunk at a time.
     * With a deadline (a microtime), it stops at the first chunk boundary
     * past it, so a queued import can carry on in a fresh job.
     *
     * Without $queueFetches the links are saved as pending and no fetch is
     * queued: on the sync queue a "queued" fetch runs there and then, and
     * a chunk of them would blow through a slice's time.
     *
     * @param  array<string, int>  $columns  from header()
     * @return int|null the offset to resume from, or null once the file is done
     *
     * @throws RuntimeException when the file is unreadable
     */
    public function importRows(string $path, int $offset, array $columns, ImportResult $result, ?float $deadline = null, bool $queueFetches = true): ?int
    {
        $handle = $this->open($path);

        try {
            fseek($handle, $offset);

            $spacing = $queueFetches ? max(0, (int) settings('import.spacing_seconds')) : null;
            $seen = [];
            $chunk = [];

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }

                $chunk[] = $row;

                if (count($chunk) >= self::CHUNK) {
                    $this->importChunk($chunk, $columns, $result, $seen, $spacing);
                    $chunk = [];

                    if ($deadline !== null && microtime(true) >= $deadline) {
                        $next = (int) ftell($handle);

                        return fgetcsv($handle, null, ',', '"', '') === false ? null : $next;
                    }
                }
            }

            if ($chunk !== []) {
                $this->importChunk($chunk, $columns, $result, $seen, $spacing);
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
     * @param  int|null  $spacing  seconds between queued fetches; null queues none
     */
    protected function importChunk(array $rows, array $columns, ImportResult $result, array &$seen, ?int $spacing): void
    {
        // On the database queue the fetch job is written in the same
        // transaction as its link, so a process killed part-way leaves both
        // or neither: never a saved link that nothing will fetch. Any other
        // queue is only told after the commit, so the sync queue never
        // fetches inside the transaction.
        $atomic = $spacing !== null && $this->queueSharesDatabase();

        /** @var list<Item> $created */
        $created = DB::transaction(function () use ($rows, $columns, $result, &$seen, $atomic, $spacing): array {
            $created = [];

            foreach ($rows as $row) {
                $value = fn (string $column): string => trim((string) ($row[$columns[$column] ?? -1] ?? ''));

                try {
                    $url = $this->normaliser->clean($value('url'));
                    $normalised = $this->normaliser->normalise($url);
                } catch (InvalidUrlException) {
                    $result->invalid++;

                    continue;
                }

                $tags = Tag::parseList(explode('|', $value('tags')));

                // Listed twice in the same file, or already in Docket: only
                // the tags are merged, so a re-run converges on the same state.
                $existing = isset($seen[$normalised])
                    ? Item::query()->find($seen[$normalised])
                    : Item::query()->where('normalized_url', $normalised)->first();

                if ($existing !== null) {
                    $existing->attachTagNames($tags);
                    $seen[$normalised] = $existing->id;
                    $result->existing++;

                    continue;
                }

                $added = $this->timestamp($value('time_added'));
                $status = ItemStatus::fromPocket($value('status'));
                $title = $value('title');

                $item = Item::query()->create([
                    'url' => $url,
                    'normalized_url' => $normalised,
                    // Pocket uses the URL as the title for links it never
                    // managed to parse; leave those for the extractor.
                    'title' => $title !== '' && $title !== $url ? mb_substr($title, 0, 1000) : null,
                    'source' => ItemSource::Pocket,
                    'status' => $status,
                    'archived_at' => $status === ItemStatus::Archived ? $added : null,
                    'added_at' => $added,
                ]);

                $item->attachTagNames($tags);
                $seen[$normalised] = $item->id;
                $result->created++;

                if ($spacing === null) {
                    continue;
                }

                if ($atomic) {
                    $this->queueFetch($item, $result, $spacing);
                } else {
                    $created[] = $item;
                }
            }

            return $created;
        });

        foreach ($created as $item) {
            $this->queueFetch($item, $result, (int) $spacing);
        }
    }

    protected function queueFetch(Item $item, ImportResult $result, int $spacing): void
    {
        FetchItemContent::dispatch($item)->delay(now()->addSeconds($result->queued * $spacing));
        $result->queued++;
    }

    /**
     * Whether queued jobs are rows in the application's own database.
     */
    protected function queueSharesDatabase(): bool
    {
        $default = config('queue.default');

        return config("queue.connections.{$default}.driver") === 'database'
            && (config("queue.connections.{$default}.connection") ?? config('database.default')) === config('database.default');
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

    protected function timestamp(string $value): Carbon
    {
        if (ctype_digit($value) && (int) $value > 0) {
            return Carbon::createFromTimestamp((int) $value);
        }

        return now();
    }
}
