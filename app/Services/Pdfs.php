<?php

namespace App\Services;

use App\Models\Item;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * PDF files kept with their items.
 *
 * @since 0.22.0
 */
class Pdfs
{
    public function __construct(private readonly Usage $usage) {}

    /**
     * @since 0.22.0
     */
    public static function path(Item $item): string
    {
        return $item->storageDirectory().'/document.pdf';
    }

    /**
     * Whether the bytes are a PDF, whatever any header or name says.
     *
     * @since 0.22.0
     */
    public static function looksLikePdf(string $contents): bool
    {
        return str_starts_with($contents, '%PDF-');
    }

    /**
     * Store the file unless there is no room for it.
     *
     * @since 0.22.0
     *
     * @throws RuntimeException if the file could not be written
     */
    public function store(Item $item, string $contents): bool
    {
        // The old file's room is free for the new one.
        if (! $this->usage->mediaBudget($item)->fits(strlen($contents) - (int) $item->pdf_bytes)) {
            return false;
        }

        if (! Storage::disk(Item::disk())->put(self::path($item), $contents)) {
            throw new RuntimeException('The PDF could not be written to storage. Check the free disk space.');
        }

        $hash = hash('sha256', $contents);

        // Text read from the file being replaced goes with it. Highlights stay.
        if ($item->pdf_text_hash !== null && $item->pdf_text_hash !== $hash) {
            $item->forceFill(['content_html' => null, 'content_text' => null, 'word_count' => 0, 'reading_time' => 0, 'excerpt' => null, 'pdf_text_note' => null]);
        }

        $item->forceFill(['pdf_bytes' => strlen($contents), 'pdf_hash' => $hash])->save();

        return true;
    }
}
