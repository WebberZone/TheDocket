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
use App\Services\Pdfs;
use App\Services\PocketImporter;
use App\Services\UrlNormaliser;
use App\Services\Usage;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Restores Docket's own export, a link at a time. It only ever adds: a link
 * already here gains missing tags, lists, highlights and, when it has none,
 * its article and PDF.
 *
 * Each link is saved in one transaction with its text, after its files have
 * been checked, so an interrupted restore never leaves a link that looks
 * complete without them. A link whose export carries no text is fetched, as
 * any import does. No export carries pictures: they are queued for download.
 *
 * @since 0.23.0
 *
 * Staged maps a file's stored name to the checked copy of it.
 *
 * @phpstan-type Staged array<string, string>
 */
class Restorer
{
    public function __construct(
        private readonly DocketZip $archive,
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
    public function run(string $folder, ?string $zipPath, int $offset, ImportResult $result, ?float $deadline = null, ?string $fetchConnection = null): ?int
    {
        $rows = @fopen($folder.'/'.DocketJsonConverter::ITEMS, 'rb');

        if ($rows === false) {
            throw new RuntimeException('Could not read the import file.');
        }

        $zip = $zipPath === null ? null : $this->archive->open($zipPath);
        $staging = $folder.'/staging';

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
                    File::deleteDirectory($staging);
                    $this->restore($data, $zip, $staging, $result, $fetchConnection ?? (string) config('queue.default'));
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
            File::deleteDirectory($staging);
            $zip?->close();
        }
    }

    /**
     * @param  array<array-key, mixed>  $data  from the file, so trusted in nothing
     */
    private function restore(array $data, ?ZipArchive $zip, string $staging, ImportResult $result, string $connection): void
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
        $files = $zip === null ? [] : $this->stage($data, $zip, $staging, $item, $url, $result);
        $text = $needsText && is_string($data['content_html'] ?? null) ? $data['content_html'] : '';
        // A full export says how each fetch went; a list of links does not.
        $full = array_key_exists('fetch_status', $data);

        // Without its file or text there is nothing to bring back.
        if ($existing === null && $placeholder && ($isEmail ? trim($text) === '' : ! isset($files['document.pdf']))) {
            $result->invalid++;
            $result->highlightsInvalid += count($highlights);

            return;
        }

        $queue = false;
        $pictures = false;
        $fetchPdf = false;
        $atomic = $this->importer->queueSharesDatabase($connection);
        $disk = Storage::disk(Item::disk());

        try {
            DB::transaction(function () use ($data, $full, $url, $normalised, $existing, $item, $files, $text, $needsText, $isEmail, $placeholder, $highlights, $result, $connection, $atomic, $disk, &$queue, &$pictures, &$fetchPdf): void {
                if ($existing === null) {
                    $item->forceFill($this->attributes($data, $full) + ['url' => $url, 'normalized_url' => $normalised])->save();
                    // A number used by a restore that was cut off may have left files.
                    $disk->deleteDirectory($item->storageDirectory());
                }

                $budget = $this->usage->mediaBudget($item);
                $stored = [];

                foreach ($files as $name => $path) {
                    $target = $item->storageDirectory().'/'.$name;

                    // Anything else already there was left by a restore that was cut off.
                    if ($disk->exists($target) && $this->storedHash($target) === hash_file('sha256', $path)) {
                        $stored[$name] = $disk->size($target);

                        continue;
                    }

                    $size = (int) filesize($path);

                    if (! $budget->fits($size)) {
                        $result->filesLeft++;

                        continue;
                    }

                    $stream = fopen($path, 'rb');
                    $written = $stream !== false && $disk->writeStream($target, $stream);

                    if (is_resource($stream)) {
                        fclose($stream);
                    }

                    if (! $written || $disk->size($target) !== $size) {
                        throw new RuntimeException('Docket could not save a restored file: the server may be out of disk space.');
                    }

                    $budget->spend($size);
                    $stored[$name] = $size;
                }

                $item->forceFill($this->fileAttributes($data, $item, $stored));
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
                    $queue = ! $placeholder && ! isset($stored['document.pdf'])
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
        } catch (Throwable $e) {
            if ($existing === null && $item->getKey() !== null) {
                $disk->deleteDirectory($item->storageDirectory());
            }

            throw $e;
        }

        $existing === null ? $result->created++ : $result->existing++;

        if (! $atomic) {
            $this->queueWork($item, $queue, $pictures, $fetchPdf, $result, $connection);
        }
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

    private function storedHash(string $path): string
    {
        $stream = Storage::disk(Item::disk())->readStream($path);

        if ($stream === null) {
            return '';
        }

        $hash = hash_init('sha256');
        hash_update_stream($hash, $stream);
        fclose($stream);

        return hash_final($hash);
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
            $url = preg_match('/^[a-z0-9]{1,128}$/iD', $id) === 1 ? "https://{$host}/{$id}" : null;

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
     * Copy an uploaded PDF out of the zip, keeping it only if it is what the
     * link says it is.
     *
     * @param  array<array-key, mixed>  $data
     * @return Staged
     */
    private function stage(array $data, ZipArchive $zip, string $staging, Item $item, string $url, ImportResult $result): array
    {
        $id = $data['id'] ?? null;

        // A link already here only takes what it has none of.
        if (! is_int($id) || (int) $item->pdf_bytes > 0 || ! in_array('document.pdf', $this->strings($data, 'files'), true)) {
            return [];
        }

        File::ensureDirectoryExists($staging);
        $path = $staging.'/document.pdf';

        if ($this->archive->extract($zip, "files/{$id}/document.pdf", $path) && $this->isPdf($path, $url)) {
            return ['document.pdf' => $path];
        }

        $result->filesLeft++;

        return [];
    }

    private function isPdf(string $path, string $url): bool
    {
        if (! Pdfs::looksLikePdf((string) file_get_contents($path, false, null, 0, 5))) {
            return false;
        }

        // An uploaded file is named by its contents.
        return parse_url($url, PHP_URL_HOST) !== Item::PDF_HOST || $url === 'https://'.Item::PDF_HOST.'/'.hash_file('sha256', $path);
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
        ] + ($backup ? [
            'ai_summary' => $this->string($data, 'ai_summary', 20000),
            'ai_summary_hash' => $this->string($data, 'ai_summary_hash', 64),
            'ai_tags' => is_array($data['ai_tags'] ?? null) ? array_slice($this->strings($data, 'ai_tags'), 0, 50) : null,
            'ai_tags_hash' => $this->string($data, 'ai_tags_hash', 64),
        ] : []);
    }

    /**
     * What the item's own columns say about the files now kept for it.
     *
     * @param  array<array-key, mixed>  $data
     * @param  array<string, int>  $stored  name => bytes
     * @return array<string, mixed>
     */
    private function fileAttributes(array $data, Item $item, array $stored): array
    {
        $attributes = [];

        if ((int) $item->pdf_bytes === 0 && isset($stored['document.pdf'])) {
            $hash = $this->storedHash(Pdfs::path($item));
            $attributes += [
                'pdf_bytes' => $stored['document.pdf'],
                'pdf_hash' => $hash,
                'pdf_text_hash' => ($data['text_from_pdf'] ?? false) === true ? $hash : null,
                'pdf_text_note' => $this->string($data, 'pdf_text_note', 500),
            ];
        }

        return $attributes;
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
