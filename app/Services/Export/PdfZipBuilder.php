<?php

namespace App\Services\Export;

use App\Models\Item;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * One zip of every PDF kept, a slice at a time. Links in the Trash are left
 * out, as the media library leaves out their images.
 *
 * @since 0.23.0
 */
class PdfZipBuilder implements ZipExport
{
    /** PDFs whose file was not in storage. */
    private int $missing = 0;

    /**
     * The items whose PDF is kept.
     *
     * @since 0.23.0
     *
     * @return Builder<Item>
     */
    public static function items(): Builder
    {
        return Item::query()->where('pdf_bytes', '>', 0);
    }

    /**
     * A readable file name, unique by the item's number.
     *
     * @since 0.23.0
     */
    public static function fileName(?string $title, int $id): string
    {
        $name = (string) preg_replace('~[\\x00-\\x1F\\x7F/\\\\:*?"<>|]+~', ' ', mb_scrub((string) $title));
        $name = trim((string) preg_replace('~\s+~u', ' ', $name), ' .');
        $name = trim((string) preg_replace('~\.pdf$~i', '', $name), ' .');

        return (mb_strcut($name, 0, 150) ?: 'PDF').' ('.$id.').pdf';
    }

    /**
     * @since 0.23.0
     */
    public function warning(): ?string
    {
        return $this->missing === 0 ? null : trans_choice('{1} :count PDF is not in this zip: its file was not found in storage.|[2,*] :count PDFs are not in this zip: their files were not found in storage.', $this->missing);
    }

    /**
     * @since 0.23.0
     */
    public function estimate(): int
    {
        return (int) self::items()->sum('pdf_bytes') + 20 * 1024 * 1024;
    }

    /**
     * @since 0.23.0
     *
     * @return array{last: int, missing: int, zip: null}
     */
    public function begin(): array
    {
        return ['last' => 0, 'missing' => 0, 'zip' => null];
    }

    /**
     * @since 0.23.0
     *
     * @param  array<string, mixed>  $at
     * @return array<string, mixed>|null
     *
     * @throws RuntimeException
     */
    public function build(string $folder, array $at, ?float $deadline = null): ?array
    {
        if (! is_dir($folder) && ! @mkdir($folder, 0700, true) && ! is_dir($folder)) {
            throw new RuntimeException(__(':app could not create the export folder. Check that storage/app is writable.'));
        }

        $this->missing = $at['missing'];
        $zip = app(ZipWriter::class);
        $zip->open($folder.'/'.ExportBuilder::ZIP, $at['zip']);
        $disk = Storage::disk(Item::disk());

        try {
            $items = self::items()->select(['id', 'title'])->where('items.id', '>', $at['last']);

            foreach ($items->lazyById(100, 'items.id', 'id') as $item) {
                $path = $item->storageDirectory().'/document.pdf';

                if (! $disk->exists($path)) {
                    $this->missing++;
                } else {
                    $stream = $disk->readStream($path);

                    if (! is_resource($stream)) {
                        throw new RuntimeException(__(':app could not read one of the saved files.'));
                    }

                    $zip->add(self::fileName($item->title, $item->id), $stream);
                    fclose($stream);
                }

                if ($deadline !== null && microtime(true) >= $deadline) {
                    return ['last' => $item->id, 'missing' => $this->missing, 'zip' => $zip->position()];
                }
            }

            $zip->finish();

            return null;
        } finally {
            $zip->close();
        }
    }

    /**
     * @since 0.23.0
     */
    public function tidy(string $folder): void
    {
        @unlink($folder.'/'.ExportBuilder::ZIP.'.directory');
    }
}
