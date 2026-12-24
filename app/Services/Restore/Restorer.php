<?php

namespace App\Services\Restore;

use App\Enums\Feature;
use App\Enums\FetchStatus;
use App\Enums\ItemSource;
use App\Enums\ItemStatus;
use App\Exceptions\InvalidUrlException;
use App\Jobs\RestoreItemImages;
use App\Models\Item;
use App\Models\ReadingList;
use App\Services\Email\EmailArticle;
use App\Services\Features;
use App\Services\HtmlSanitiser;
use App\Services\ImageLocaliser;
use App\Services\Import\DocketJsonConverter;
use App\Services\ImportResult;
use App\Services\PocketImporter;
use App\Services\UrlNormaliser;
use App\Services\Usage;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Restores Docket's own export, a link at a time. It only ever adds: a link
 * already here gains missing tags, lists, highlights and, when it has none,
 * its note and article.
 *
 * Each link is saved in one transaction with its text. A link whose export
 * carries no text is fetched, as any import does. No export carries files:
 * pictures and linked PDFs are queued for download, and an uploaded PDF
 * comes back with its text and waits to be uploaded again.
 *
 * @since 0.23.0
 */
class Restorer
{
    public function __construct(
        private readonly UrlNormaliser $normaliser,
        private readonly HtmlSanitiser $sanitiser,
        private readonly PocketImporter $importer,
        private readonly Usage $usage,
    ) {}

    /**
     * Restore from a byte offset of the prepared items.
     *
     * @since 0.23.0
     *
     * @return int|null the offset to carry on from, or null once everything is in
     *
     * @throws RuntimeException
     */
    public function run(string $folder, int $offset, ImportResult $result, ?float $deadline = null, ?string $fetchConnection = null): ?int
    {
        $rows = @fopen($folder.'/'.DocketJsonConverter::ITEMS, 'rb');

        if ($rows === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        try {
            $extras = json_decode((string) @file_get_contents($folder.'/'.DocketJsonConverter::EXTRAS), true);
            $extras = is_array($extras) ? $extras : [];
            $sections = app(SectionRestorer::class);

            // Before the first link: reading speed and feed limits decide what follows.
            if ($offset === 0) {
                $sections->preferences($extras);
            }

            fseek($rows, $offset);

            while (($line = fgets($rows)) !== false) {
                $data = json_decode($line, true);

                if (is_array($data)) {
                    $this->restore($data, $result, $fetchConnection ?? (string) config('queue.default'));
                }

                if ($deadline !== null && microtime(true) >= $deadline) {
                    return (int) ftell($rows);
                }
            }

            try {
                $sections->restore($extras, $result);
            } catch (LockTimeoutException) {
                // Feeds are busy: the same step again in the next slice.
                return (int) ftell($rows);
            }

            return null;
        } finally {
            fclose($rows);
        }
    }

    /**
     * @param  array<array-key, mixed>  $data  from the file, so trusted in nothing
     */
    private function restore(array $data, ImportResult $result, string $connection): void
    {
        [$url, $normalised] = $this->address($data);
        $highlights = array_values(array_filter((array) ($data['highlights'] ?? []), 'is_array'));

        if ($url === null) {
            $result->invalid++;
            $result->highlightsInvalid += count($highlights);

            return;
        }

        $existing = Item::withTrashed()->where('normalized_url', $normalised)->first();
        $item = $existing ?? new Item();

        if ($existing === null && $this->usage->itemsRemaining() === 0) {
            $result->limited++;
            $result->highlightsLimited += count($highlights);

            return;
        }

        $placeholder = in_array(parse_url($url, PHP_URL_HOST), [Item::EMAIL_HOST, Item::PDF_HOST], true);
        $isEmail = parse_url($url, PHP_URL_HOST) === Item::EMAIL_HOST;
        $needsText = $existing === null || ! $existing->hasArticle();
        $text = $needsText && is_string($data['content_html'] ?? null) ? $data['content_html'] : '';
        // A full export says how each fetch went; a list of links does not.
        $full = array_key_exists('fetch_status', $data);

        // An email without its text is nothing; an uploaded PDF keeps its details.
        if ($existing === null && $isEmail && trim($text) === '') {
            $result->invalid++;
            $result->highlightsInvalid += count($highlights);

            return;
        }

        $queue = false;
        $pictures = false;
        $fetchPdf = false;
        $atomic = $this->importer->queueSharesDatabase($connection);

        DB::transaction(function () use ($data, $full, $url, $normalised, $existing, $item, $text, $needsText, $isEmail, $placeholder, $highlights, $result, $connection, $atomic, &$queue, &$pictures, &$fetchPdf): void {
            if ($existing === null) {
                $item->forceFill($this->offered($this->attributes($data, $full), $result) + ['url' => $url, 'normalized_url' => $normalised])->save();
            }

            // Never over a note written here.
            if ($existing !== null && $item->note === null) {
                $item->forceFill($this->offered(['note' => $this->note($data)], $result));
            }

            if ($existing === null && $placeholder && ! $isEmail) {
                // The hash lets the same file, uploaded again, attach itself.
                $item->forceFill(['pdf_hash' => basename($url)] + $this->pdfText($data));
            }

            $article = trim($text) === '' ? [] : $this->article($data, $text, $isEmail);
            $item->forceFill($article);
            // A linked PDF's file is not in the export: fetch it again.
            $linkedPdf = ! $placeholder && $needsText && ($data['pdf_linked'] ?? false) === true
                && (int) $item->pdf_bytes === 0 && app(Features::class)->enabled(Feature::Pdfs);

            if ($linkedPdf) {
                // The same file arriving again then keeps the text read from it.
                $item->forceFill($this->pdfText($data));
            }

            if ($existing === null && ! $item->hasArticle()) {
                $status = FetchStatus::tryFrom((string) $this->string($data, 'fetch_status'));
                // A backup keeps what was already found to have no article.
                $queue = ! $placeholder
                    && ($linkedPdf || ! $full || ! in_array($status, [FetchStatus::Failed, FetchStatus::NoArticle], true));
                $item->forceFill($queue ? ['fetch_status' => FetchStatus::Pending] : [
                    'fetch_status' => $full && $status !== null ? $status : FetchStatus::NoArticle,
                    'fetch_error' => $this->string($data, 'fetch_error', 1000),
                    'fetched_at' => $this->date($data['fetched_at'] ?? null),
                ]);
            }

            $item->save();
            $item->attachTagNames($this->strings($data, 'tags'));
            $this->addLists($item, $this->strings($data, 'lists'));

            foreach ($highlights as $highlight) {
                $highlight['created_at'] = $this->date($highlight['created_at'] ?? null);

                if ($item->addHighlight($highlight) === null && is_string($highlight['quote'] ?? null) && trim($highlight['quote']) !== '') {
                    $result->highlightsCapped++;
                }
            }

            // A linked PDF with its text back is never fetched as a page, which
            // could replace that text: only its file is downloaded.
            $fetchPdf = $linkedPdf && $item->hasArticle();
            $queue = $queue || ($linkedPdf && ! $fetchPdf);
            // A fetch brings its own pictures.
            $pictures = $fetchPdf || (! $queue && ($existing === null || $article !== [])
                && (str_contains((string) $item->content_html, ImageLocaliser::ORIGINAL.'=')
                    || ($item->lead_image_path === null && $item->lead_image_url !== null)));

            if ($atomic) {
                $this->queueWork($item, $queue, $pictures, $fetchPdf, $result, $connection);
            }
        });

        if ($existing === null && (($placeholder && ! $isEmail) || ($data['pdf_linked'] ?? false) === true) && ! app(Features::class)->available(Feature::Pdfs)) {
            $result->leaveOut(Feature::Pdfs);
        }

        $existing === null ? $result->created++ : $result->existing++;

        if (! $atomic) {
            $this->queueWork($item, $queue, $pictures, $fetchPdf, $result, $connection);
        }
    }

    /**
     * Without what belongs to a feature this Docket does not offer.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function offered(array $attributes, ImportResult $result): array
    {
        $features = app(Features::class);
        $owned = [
            [Feature::Reminders, ['remind_on', 'reminder_emailed_at']],
            [Feature::Ai, ['ai_summary', 'ai_summary_hash', 'ai_tags', 'ai_tags_hash']],
            [Feature::Notes, ['note']],
        ];

        foreach ($owned as [$feature, $columns]) {
            $kept = array_intersect_key($attributes, array_flip($columns));

            if (array_filter($kept) !== [] && ! $features->available($feature)) {
                $result->leaveOut($feature);
                $attributes = array_diff_key($attributes, $kept);
            }
        }

        return $attributes;
    }

    private function queueWork(Item $item, bool $fetch, bool $pictures, bool $pdf, ImportResult $result, string $connection): void
    {
        $spacing = max(0, (int) settings('import.spacing_seconds'));

        if ($fetch) {
            $this->importer->queueFetch($item, $result, $spacing, $connection);
        } elseif ($pictures) {
            RestoreItemImages::dispatch($item, $pdf)
                ->onConnection($connection)
                ->delay(now()->addSeconds(($result->queued + $result->imagesQueued) * $spacing));
            $result->imagesQueued++;
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    private function pdfText(array $data): array
    {
        $hash = $this->string($data, 'pdf_hash');

        return ($data['text_from_pdf'] ?? false) === true && preg_match('/^[a-f0-9]{64}$/D', (string) $hash) === 1
            ? ['pdf_text_hash' => $hash, 'pdf_text_note' => $this->string($data, 'pdf_text_note', 500)]
            : [];
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array{0: string|null, 1: string}
     */
    private function address(array $data): array
    {
        $id = $this->string($data, 'placeholder_id');

        if ($id !== null) {
            $host = ($data['placeholder'] ?? '') === 'pdf' ? Item::PDF_HOST : Item::EMAIL_HOST;
            // An uploaded PDF is named by the hash of its contents.
            $shape = $host === Item::PDF_HOST ? '/^[a-f0-9]{64}$/D' : '/^[a-z0-9]{1,128}$/iD';
            $url = preg_match($shape, $id) === 1 ? "https://{$host}/{$id}" : null;

            return [$url, (string) $url];
        }

        try {
            $url = $this->normaliser->clean((string) $this->string($data, 'url'));

            return [$url, $this->normaliser->normalise($url)];
        } catch (InvalidUrlException) {
            return [null, ''];
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, bool $backup): array
    {
        $web = function (string $key) use ($data): ?string {
            $value = $this->string($data, $key);

            return $value !== null && strlen($value) <= 2048 && preg_match('~^https?://[^\s"<>]+$~i', $value) === 1 ? $value : null;
        };
        $status = ItemStatus::tryFrom((string) $this->string($data, 'status')) ?? ItemStatus::Unread;
        $favourite = ($data['is_favourite'] ?? false) === true;
        $added = $this->date($data['added_at'] ?? null) ?? now();
        $progress = $data['read_progress'] ?? 0;
        $remind = $this->string($data, 'remind_on');
        $title = trim((string) $this->string($data, 'title', 1000));

        return [
            'title' => $title === '' ? null : $title,
            'note' => $this->note($data),
            'resolved_url' => $web('resolved_url'),
            'lead_image_url' => $web('lead_image_url'),
            'author' => $this->string($data, 'author', 1000),
            'site_name' => $this->string($data, 'site_name', 1000),
            'excerpt' => $this->string($data, 'excerpt', 2000),
            'language' => $this->string($data, 'language', 20),
            'published_at' => $this->date($data['published_at'] ?? null),
            'status' => $status,
            'archived_at' => $status === ItemStatus::Archived ? ($this->date($data['archived_at'] ?? null) ?? $added) : null,
            'is_favourite' => $favourite,
            'favourited_at' => $favourite ? ($this->date($data['favourited_at'] ?? null) ?? $added) : null,
            'read_progress' => is_numeric($progress) ? max(0.0, min(1.0, (float) $progress)) : 0.0,
            'last_read_at' => $this->date($data['last_read_at'] ?? null),
            'source' => ($backup ? ItemSource::tryFrom((string) $this->string($data, 'source')) : null) ?? ItemSource::Import,
            'added_at' => $added,
            'remind_on' => $remind !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $remind) === 1 ? $this->date($remind) : null,
            'reminder_emailed_at' => $remind !== null ? $this->date($data['reminder_emailed_at'] ?? null) : null,
        ] + ($backup ? [
            'ai_summary' => $this->string($data, 'ai_summary', 20000),
            'ai_summary_hash' => $this->string($data, 'ai_summary_hash', 64),
            'ai_tags' => is_array($data['ai_tags'] ?? null) ? array_slice($this->strings($data, 'ai_tags'), 0, 50) : null,
            'ai_tags_hash' => $this->string($data, 'ai_tags_hash', 64),
        ] : []);
    }

    /**
     * @since 0.23.0
     *
     * @param  array<array-key, mixed>  $data
     */
    private function note(array $data): ?string
    {
        return Item::cleanNote($this->string($data, 'note', Item::MAX_NOTE));
    }

    /**
     * The article, sanitized again. Its pictures are not in the export, so no
     * image keeps a source; the download job fills them in.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    private function article(array $data, string $html, bool $isEmail): array
    {
        if ($isEmail) {
            $email = app(EmailArticle::class);
            $fields = $email->fields($email->clean($html));

            // A backup says what the excerpt was and when it arrived.
            return array_key_exists('excerpt', $data)
                ? ['excerpt' => $this->string($data, 'excerpt', 2000), 'fetched_at' => $this->date($data['fetched_at'] ?? null)] + $fields
                : $fields;
        }

        $html = (string) preg_replace('~(<img\b[^>]*?)\ssrc="[^"]*"~i', '$1', $this->sanitiser->sanitise($html));

        if (trim(strip_tags($html, '<img>')) === '') {
            return [];
        }

        $text = HtmlSanitiser::toText($html);
        $words = HtmlSanitiser::wordCount($text);

        return [
            'content_html' => $html,
            'content_text' => $text,
            'word_count' => $words,
            'reading_time' => $words > 0 ? (int) max(1, ceil($words / max(1, (int) settings('words_per_minute')))) : 0,
            'fetch_status' => FetchStatus::tryFrom((string) $this->string($data, 'fetch_status')) === FetchStatus::Failed ? FetchStatus::Failed : FetchStatus::Fetched,
            'fetch_error' => $this->string($data, 'fetch_error', 1000),
            'fetched_at' => $this->date($data['fetched_at'] ?? null) ?? now(),
        ];
    }

    /**
     * @param  list<string>  $names
     */
    private function addLists(Item $item, array $names): void
    {
        $ids = [];

        foreach ($names as $name) {
            $name = mb_substr(trim($name), 0, 100);

            if ($name !== '') {
                $ids[] = ReadingList::query()->firstOrCreate(['name' => $name])->id;
            }
        }

        $item->readingLists()->syncWithoutDetaching($ids);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function string(array $data, string $key, int $limit = 4096): ?string
    {
        return is_string($data[$key] ?? null) ? mb_substr($data[$key], 0, $limit) : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    private function strings(array $data, string $key): array
    {
        return array_values(array_filter((array) ($data[$key] ?? []), 'is_string'));
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        try {
            $date = is_int($value) || is_numeric($value) ? Carbon::createFromTimestamp((int) $value) : Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }

        return $date->year >= 1970 && $date->year <= 9999 ? $date->setTimezone((string) config('app.timezone')) : null;
    }
}
