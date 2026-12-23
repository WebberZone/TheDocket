<?php

namespace App\Jobs;

use App\Enums\Feature;
use App\Models\Item;
use App\Services\Features;
use App\Services\Pdf\PdfText;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Read the text of an item's PDF.
 *
 * @since 0.22.0
 */
class ExtractPdfText implements ShouldQueue
{
    use Queueable;

    /** A file that fails is not tried again. */
    public int $tries = 1;

    public int $timeout = 120;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Item $item) {}

    /**
     * @since 0.22.0
     */
    public function handle(PdfText $text): void
    {
        if (! app(Features::class)->enabled(Feature::Pdfs)) {
            return;
        }

        @set_time_limit($this->timeout);
        ignore_user_abort(true);

        $text->extract($this->item);
    }

    /**
     * @since 0.22.0
     */
    public function failed(?Throwable $exception): void
    {
        $this->item->forceFill(['pdf_text_hash' => $this->item->pdf_hash, 'pdf_text_note' => 'The text of this PDF could not be read.'])->saveQuietly();
    }
}
