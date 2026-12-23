<?php

namespace App\Services\Restore;

use App\Enums\FetchStatus;
use App\Enums\ItemSource;
use App\Enums\ItemStatus;
use App\Exceptions\InvalidUrlException;
use App\Models\Item;
use App\Models\ReadingList;
use App\Services\Email\EmailArticle;
use App\Services\HtmlSanitiser;
use App\Services\ImageLocaliser;
use App\Services\Import\DocketJsonConverter;
use App\Services\ImportResult;
use App\Services\MediaIndex;
use App\Services\Pdfs;
use App\Services\PocketImporter;
use App\Services\ThumbnailService;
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
 * its article and files.
 *
 * Each link is saved in one transaction with its text, after its files have
 * been checked, so an interrupted restore never leaves a link that looks
 * complete without them. Without the zip there are no files and no article
 * text to take: each link is fetched, as any import does.
 *
 * @since 0.23.0
 *
 * Staged maps a file's stored name to the checked copy of it.
 *
 * @phpstan-type Staged array<string, string>
 */
class Restorer
{
    /** Uncompressed size a page copy may reach: it is read into memory to be shown. */
    private const MAX_PAGE_COPY = 64 * 1048576;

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
        $files = $zip === null ? [] : $this->stage($data, $zip, $staging, $item, $url, $needsText, $result);
        // Text comes from the zip, or with an email, which has nowhere to be fetched from.
        $text = $needsText && ($zip !== null || $isEmail) && is_string($data['content_html'] ?? null) ? $data['content_html'] : '';

        // Without its file or text there is nothing to bring back.
        if ($existing === null && $placeholder && ($isEmail ? trim($text) === '' : ! isset($files['document.pdf']))) {
            $result->invalid++;
            $result->highlightsInvalid += count($highlights);

            return;
        }

        $queue = false;
        $atomic = $this->importer->queueSharesDatabase($connection);
        $disk = Storage::disk(Item::disk());

        try {
            DB::transaction(function () use ($data, $zip, $url, $normalised, $existing, $item, $files, $text, $isEmail, $placeholder, $highlights, $result, $connection, $atomic, $disk, &$queue): void {
                if ($existing === null) {
                    $item->forceFill($this->attributes($data, $zip !== null) + ['url' => $url, 'normalized_url' => $normalised])->save();
                    // A number used by a restore that was cut off may have left files.
                    $disk->deleteDirectory($item->storageDirectory());
                }

                $budget = $this->usage->mediaBudget($item);
                $stored = [];

                foreach ($files as $name => $path) {
                    $target = $item->storageDirectory().'/'.$name;

                    // Anything else already there was left by a restore that was cut off.
                    if ($disk->exists($target) && (in_array($name, [$item->lead_image_path, $item->screenshot_path], true)
                        || $this->storedHash($target) === hash_file('sha256', $path))) {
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

                if (trim($text) !== '') {
                    $item->forceFill($this->article($data, $text, $item, $isEmail, $stored));
                }

                if ($existing === null && ! $item->hasArticle()) {
                    $status = FetchStatus::tryFrom((string) $this->string($data, 'fetch_status'));
                    // A backup keeps what was already found to have no article.
                    $queue = ! $placeholder && ! isset($stored['document.pdf'])
                        && ($zip === null || ! in_array($status, [FetchStatus::Failed, FetchStatus::NoArticle], true));
                    $item->forceFill($queue ? ['fetch_status' => FetchStatus::Pending] : [
                        'fetch_status' => $zip !== null && $status !== null ? $status : FetchStatus::NoArticle,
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

                if ($queue && $atomic) {
                    $this->importer->queueFetch($item, $result, max(0, (int) settings('import.spacing_seconds')), $connection);
                }
            });
        } catch (Throwable $e) {
            if ($existing === null && $item->getKey() !== null) {
                $disk->deleteDirectory($item->storageDirectory());
            }

            throw $e;
        }

        $existing === null ? $result->created++ : $result->existing++;

        if ($queue && ! $atomic) {
            $this->importer->queueFetch($item, $result, max(0, (int) settings('import.spacing_seconds')), $connection);
        }

        if ($files !== []) {
            foreach (array_unique(array_filter([$item->lead_image_path, $item->screenshot_path])) as $name) {
                app(ThumbnailService::class)->generate($item, $name);
            }

            app(MediaIndex::class)->syncItem($item);
        }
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
     * Copy the files this link needs out of the zip, keeping only those that
     * are what their names say.
     *
     * @param  array<array-key, mixed>  $data
     * @return Staged
     */
    private function stage(array $data, ZipArchive $zip, string $staging, Item $item, string $url, bool $needsText, ImportResult $result): array
    {
        $id = $data['id'] ?? null;
        $files = [];

        if (! is_int($id)) {
            return [];
        }

        File::ensureDirectoryExists($staging);

        foreach (array_unique($this->strings($data, 'files')) as $name) {
            $image = preg_match('/^'.ImageLocaliser::FILENAME_PATTERN.'$/D', $name) === 1;

            // A link already here only takes what it has none of.
            $wanted = match (true) {
                $name === 'document.pdf' => (int) $item->pdf_bytes === 0,
                $name === 'page.html.gz' => $item->page_copy_at === null,
                $image => $needsText,
                default => false,
            };

            if (! $wanted) {
                continue;
            }

            $path = $staging.'/'.$name;
            $good = $this->archive->extract($zip, "files/{$id}/{$name}", $path) && match (true) {
                $name === 'document.pdf' => $this->isPdf($path, $url),
                $name === 'page.html.gz' => $this->isPageCopy($path),
                default => (ImageLocaliser::TYPES[(string) (new \finfo(FILEINFO_MIME_TYPE))->file($path)] ?? null) === pathinfo($name, PATHINFO_EXTENSION),
            };

            if ($good) {
                $files[$name] = $path;
            } else {
                $result->filesLeft++;
            }
        }

        return $files;
    }

    private function isPdf(string $path, string $url): bool
    {
        if (! Pdfs::looksLikePdf((string) file_get_contents($path, false, null, 0, 5))) {
            return false;
        }

        // An uploaded file is named by its contents.
        return parse_url($url, PHP_URL_HOST) !== Item::PDF_HOST || $url === 'https://'.Item::PDF_HOST.'/'.hash_file('sha256', $path);
    }

    private function isPageCopy(string $path): bool
    {
        $handle = fopen($path, 'rb');
        $inflate = inflate_init(ZLIB_ENCODING_GZIP);

        if ($handle === false || $inflate === false) {
            return false;
        }

        try {
            $size = 0;

            while (! feof($handle)) {
                $plain = @inflate_add($inflate, (string) fread($handle, 8192));

                if ($plain === false || ($size += strlen($plain)) > self::MAX_PAGE_COPY) {
                    return false;
                }
            }

            return inflate_get_status($inflate) === ZLIB_STREAM_END;
        } finally {
            fclose($handle);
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

        if ($item->lead_image_path === null && isset($stored[(string) $this->string($data, 'lead_image_path')])) {
            $attributes['lead_image_path'] = $this->string($data, 'lead_image_path');
        }

        if ($item->screenshot_path === null && isset($stored[(string) $this->string($data, 'screenshot_path')])) {
            $attributes += [
                'screenshot_path' => $this->string($data, 'screenshot_path'),
                'screenshot_status' => 'ready',
                'screenshot_at' => $this->date($data['screenshot_at'] ?? null) ?? now(),
            ];
        }

        if ((int) $item->pdf_bytes === 0 && isset($stored['document.pdf'])) {
            $hash = $this->storedHash(Pdfs::path($item));
            $attributes += [
                'pdf_bytes' => $stored['document.pdf'],
                'pdf_hash' => $hash,
                'pdf_text_hash' => ($data['text_from_pdf'] ?? false) === true ? $hash : null,
                'pdf_text_note' => $this->string($data, 'pdf_text_note', 500),
            ];
        }

        if ($item->page_copy_at === null && isset($stored['page.html.gz'])) {
            $attributes += [
                'page_copy_at' => $this->date($data['page_copy_at'] ?? null) ?? now(),
                'page_copy_bytes' => $stored['page.html.gz'],
            ];
        }

        return $attributes;
    }

    /**
     * The article, sanitized again, with its images pointed at this item and
     * any other address inside Docket removed.
     *
     * @param  array<array-key, mixed>  $data
     * @param  array<string, int>  $stored
     * @return array<string, mixed>
     */
    private function article(array $data, string $html, Item $item, bool $isEmail, array $stored): array
    {
        if ($isEmail) {
            $email = app(EmailArticle::class);
            $fields = $email->fields($email->clean($html));

            // A backup says what the excerpt was and when it arrived.
            return array_key_exists('excerpt', $data)
                ? ['excerpt' => $this->string($data, 'excerpt', 2000), 'fetched_at' => $this->date($data['fetched_at'] ?? null)] + $fields
                : $fields;
        }

        $old = is_int($data['id'] ?? null) ? $data['id'] : 0;
        $html = (string) preg_replace_callback(
            '~(<img\b[^>]*?)\ssrc="([^"]*)"~i',
            function (array $img) use ($old, $item, $stored): string {
                if (preg_match('~^/items/'.$old.'/images/('.ImageLocaliser::FILENAME_PATTERN.')/view$~D', $img[2], $local) === 1 && isset($stored[$local[1]])) {
                    return $img[1].' src="'.route('items.image', ['item' => $item, 'filename' => $local[1]], false).'"';
                }

                return $img[1];
            },
            $this->sanitiser->sanitise($html),
        );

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
