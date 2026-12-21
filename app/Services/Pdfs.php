<?php

namespace App\Services;

use App\Models\Item;
use Illuminate\Support\Facades\Storage;

/**
 * PDF files kept with their items. The text inside is not read.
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
     */
    public function store(Item $item, string $contents): bool
    {
        // The old file's room is free for the new one.
        if (! $this->usage->mediaBudget($item)->fits(strlen($contents) - (int) $item->pdf_bytes)) {
            return false;
        }

        Storage::disk(Item::disk())->put(self::path($item), $contents);
        $item->forceFill(['pdf_bytes' => strlen($contents)])->save();

        return true;
    }
}
