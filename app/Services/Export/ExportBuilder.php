<?php

namespace App\Services\Export;

use App\Models\Item;
use App\Services\Exporter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Builds an export zip (links.json, settings.json and, in a full export, the
 * uploaded PDFs) in three steps that can each stop at a deadline and carry on:
 * the JSON, its entries in the zip, then the files.
 *
 * @since 0.23.0
 *
 * @phpstan-type Checkpoint array{stage: string, full: bool, rows: bool, last: int, json: int, list: int, read: int, zip: array{zip: int, directory: int, count: int}|null}
 */
class ExportBuilder
{
    public const ZIP = 'library.zip';

    public const JSON = 'links.json';

    public const SETTINGS = 'settings.json';

    /** Lists the files still to be packed. */
    private const LIST = 'files.txt';

    /** Why the finished zip is past what a restore accepts, if it is. */
    public ?string $warning = null;

    public function __construct(private readonly Exporter $exporter) {}

    /**
     * Delete the working copies, once the finished zip has been recorded. A
     * slice that is killed before then has to find them again.
     *
     * @since 0.23.0
     */
    public function tidy(string $folder): void
    {
        foreach ([self::JSON, self::SETTINGS, self::LIST, self::ZIP.'.directory'] as $name) {
            @unlink($folder.'/'.$name);
        }
    }

    /**
     * @since 0.23.0
     *
     * @return Checkpoint
     */
    public static function start(bool $full = true): array
    {
        return ['stage' => 'json', 'full' => $full, 'rows' => false, 'last' => 0, 'json' => 0, 'list' => 0, 'read' => 0, 'zip' => null];
    }

    /**
     * A rough size of the finished export, the working copy of its JSON included.
     *
     * @since 0.23.0
     */
    public function estimate(): int
    {
        $text = (int) Item::query()->selectRaw('coalesce(sum(coalesce(length(cast(content_html as blob)), 0) + coalesce(length(cast(content_text as blob)), 0) + 2048), 0) as total')->value('total');
        $files = (int) Item::query()->where('url', 'like', 'https://'.Item::PDF_HOST.'/%')->sum('pdf_bytes');

        return 2 * (int) ($text * 1.2) + $files + 20 * 1024 * 1024;
    }

    /**
     * Build into $folder from a checkpoint until done or the deadline passes.
     *
     * @since 0.23.0
     *
     * @param  Checkpoint  $at
     * @return Checkpoint|null null once the zip is finished
     *
     * @throws RuntimeException
     */
    public function build(string $folder, array $at, ?float $deadline = null): ?array
    {
        if (! is_dir($folder) && ! @mkdir($folder, 0700, true) && ! is_dir($folder)) {
            throw new RuntimeException('Docket could not create the export folder. Check that storage/app is writable.');
        }

        $due = fn (): bool => $deadline !== null && microtime(true) >= $deadline;
        $this->warning = null;

        // Only a saved "files" checkpoint proves the JSON is safely in the zip.
        if ($at['stage'] === 'files') {
            @unlink($folder.'/'.self::JSON);
            @unlink($folder.'/'.self::SETTINGS);
        }

        if ($at['stage'] === 'json') {
            $at = $this->writeJson($folder, $at, $due);

            if ($at['stage'] === 'json' || $due()) {
                return $at;
            }
        }

        $zip = app(ZipWriter::class);
        $zip->open($folder.'/'.self::ZIP, $at['zip']);

        try {
            if ($at['stage'] === 'zip') {
                // First, as a damaged zip is recognized by its first entry.
                $this->addFile($zip, self::JSON, $folder.'/'.self::JSON);
                $this->addFile($zip, self::SETTINGS, $folder.'/'.self::SETTINGS);
                $at = ['stage' => 'files', 'zip' => $zip->position()] + $at;

                if ($due()) {
                    return $at;
                }
            }

            $list = fopen($folder.'/'.self::LIST, 'rb');

            if ($list === false) {
                throw new RuntimeException('Docket could not carry on with the export. Start it again.');
            }

            fseek($list, $at['read']);
            $disk = Storage::disk(Item::disk());

            try {
                while (($line = fgets($list)) !== false) {
                    [$id, $name] = explode('/', rtrim($line, "\n"), 2);
                    $path = 'items/'.$id.'/'.$name;

                    // Deleted since it was listed: the restore copes without it.
                    if ($disk->exists($path)) {
                        $stream = $disk->readStream($path);

                        if (! is_resource($stream)) {
                            throw new RuntimeException('Docket could not read one of the saved files.');
                        }

                        $zip->add('files/'.$id.'/'.$name, $stream);
                        fclose($stream);
                    }

                    if ($due()) {
                        return ['read' => (int) ftell($list), 'zip' => $zip->position()] + $at;
                    }
                }
            } finally {
                fclose($list);
            }

            $count = $zip->position()['count'];
            $zip->finish();
            clearstatcache();
            $this->warning = $this->restoreWarning($count, $at['json'], (int) filesize($folder.'/'.self::ZIP));

            return null;
        } finally {
            $zip->close();
        }
    }

    /**
     * Says which restore limit the finished zip is past, if any.
     *
     * @since 0.23.0
     */
    private function restoreWarning(int $files, int $json, int $total): ?string
    {
        $over = array_keys(array_filter([
            'too many files' => $files > (int) config('docket.restore.max_entries'),
            'a links.json that is too large' => $json > (int) config('docket.restore.max_json_kb') * 1024,
            'too much data in all' => $total > (int) config('docket.restore.max_total_kb') * 1024,
        ]));

        if ($over === []) {
            return null;
        }

        return 'This export is complete, but Docket will not restore it as it stands: it has '.implode(' and ', $over).'. '
            .(config('docket.hosted') ? 'Contact support before you rely on it.' : 'Raise the docket.restore limits in config/docket.php on the server you restore it to.');
    }

    /**
     * @param  Checkpoint  $at
     * @param  callable(): bool  $due
     * @return Checkpoint
     */
    private function writeJson(string $folder, array $at, callable $due): array
    {
        $json = $this->resume($folder.'/'.self::JSON, $at['json']);
        $list = $this->resume($folder.'/'.self::LIST, $at['list']);
        // Items left out move "last" on, so this cannot be told from it.
        $first = ! $at['rows'];
        $done = true;

        try {
            $full = $at['full'];

            if ($at['json'] === 0) {
                $settings = $this->exporter->settings($full);

                if (@file_put_contents($folder.'/'.self::SETTINGS, $settings) !== strlen($settings)) {
                    throw new RuntimeException('Docket could not write the whole export: the server may be out of disk space.');
                }

                $this->write($json, $this->exporter->opening($full));
            }

            $items = Item::query()->when(! $full, fn ($query) => $query->withoutBodies())
                ->with($full ? ['tags', 'readingLists', 'highlights'] : ['tags', 'readingLists'])
                ->where('items.id', '>', $at['last']);

            foreach ($items->lazyById($full ? 25 : 500, 'items.id', 'id') as $item) {
                // Links only is a list of links: an email or uploaded file has no address.
                if ($full || ! $item->hasNoPage()) {
                    $files = $full ? $this->exporter->files($item) : [];
                    $line = $full ? $this->exporter->itemToArray($item) + ['files' => $files] : $this->exporter->linkToArray($item);
                    $this->write($json, $this->exporter->line($line, $first));

                    foreach ($files as $name) {
                        $this->write($list, $item->id.'/'.$name."\n");
                    }

                    $first = false;
                    $at['rows'] = true;
                }

                $at['last'] = $item->id;

                if ($due()) {
                    $done = false;
                    break;
                }
            }

            if ($done) {
                $this->write($json, Exporter::CLOSING);
                $at['stage'] = 'zip';
            }

            if (! fflush($json) || ! fflush($list)) {
                throw new RuntimeException('Docket could not write the whole export: the server may be out of disk space.');
            }

            return ['json' => (int) ftell($json), 'list' => (int) ftell($list)] + $at;
        } finally {
            fclose($json);
            fclose($list);
        }
    }

    private function addFile(ZipWriter $zip, string $name, string $path): void
    {
        $stream = @fopen($path, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Docket could not carry on with the export. Start it again.');
        }

        try {
            $zip->add($name, $stream);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return resource
     */
    private function resume(string $path, int $length)
    {
        $handle = @fopen($path, 'c+b');

        if ($handle === false || (fstat($handle)['size'] ?? 0) < $length || ! ftruncate($handle, $length)) {
            throw new RuntimeException('Docket could not carry on with the export. Start it again.');
        }

        fseek($handle, $length);

        return $handle;
    }

    /**
     * @param  resource  $handle
     */
    protected function write($handle, string $text): void
    {
        if (@fwrite($handle, $text) !== strlen($text)) {
            throw new RuntimeException('Docket could not write the whole export: the server may be out of disk space.');
        }
    }
}
