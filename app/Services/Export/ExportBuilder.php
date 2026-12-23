<?php

namespace App\Services\Export;

use App\Models\Item;
use App\Services\Exporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Builds the Everything zip (docket.json and the files kept with each item)
 * in three steps that can each stop at a deadline and carry on: the JSON, its
 * entry in the zip, then the files.
 *
 * @since 0.23.0
 *
 * @phpstan-type Checkpoint array{stage: string, last: int, json: int, list: int, read: int, zip: array{zip: int, directory: int, count: int}|null}
 */
class ExportBuilder
{
    public const ZIP = 'library.zip';

    public const JSON = 'docket.json';

    /** Lists the files still to be packed. */
    private const LIST = 'files.txt';

    public function __construct(private readonly Exporter $exporter) {}

    /**
     * @since 0.23.0
     *
     * @return Checkpoint
     */
    public static function start(): array
    {
        return ['stage' => 'json', 'last' => 0, 'json' => 0, 'list' => 0, 'read' => 0, 'zip' => null];
    }

    /**
     * A rough size of the finished export, the working copy of its JSON included.
     *
     * @since 0.23.0
     */
    public function estimate(): int
    {
        $text = (int) Item::query()->selectRaw('coalesce(sum(coalesce(length(cast(content_html as blob)), 0) + coalesce(length(cast(content_text as blob)), 0) + 2048), 0) as total')->value('total');
        $files = (int) Item::query()->selectRaw('coalesce(sum(page_copy_bytes + pdf_bytes), 0) as total')->value('total')
            + (int) DB::table('media_images')->sum(DB::raw('bytes - thumbnail_bytes'));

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
                $this->addFile($zip, self::JSON, $folder.'/'.self::JSON);
                @unlink($folder.'/'.self::JSON);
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

            $zip->finish();
            @unlink($folder.'/'.self::LIST);

            return null;
        } finally {
            $zip->close();
        }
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
        $first = $at['last'] === 0;
        $done = true;

        try {
            if ($at['json'] === 0) {
                $this->write($json, $this->exporter->opening(everything: true));
            }

            foreach (Item::query()->with(['tags', 'readingLists', 'highlights'])->where('items.id', '>', $at['last'])->lazyById(25, 'items.id', 'id') as $item) {
                $files = $this->exporter->files($item);
                $this->write($json, $this->exporter->line($this->exporter->itemToArray($item) + ['files' => $files], $first));

                foreach ($files as $name) {
                    $this->write($list, $item->id.'/'.$name."\n");
                }

                $first = false;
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
