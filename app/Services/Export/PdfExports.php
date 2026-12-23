<?php

namespace App\Services\Export;

use App\Enums\Feature;
use App\Services\Features;

/**
 * The media library's "Download PDFs": run, kept and cleaned up like the full
 * library export, but on its own, so neither replaces the other.
 *
 * @since 0.23.0
 */
class PdfExports extends Exports
{
    public const KEY = 'system.export.pdfs';

    public function __construct(PdfZipBuilder $builder)
    {
        parent::__construct($builder);
    }

    /**
     * Offered only with both the media library and PDFs on.
     *
     * @since 0.23.0
     */
    public function enabled(): bool
    {
        $features = app(Features::class);

        return $features->enabled(Feature::Media) && $features->enabled(Feature::Pdfs);
    }

    /**
     * @since 0.23.0
     */
    public function progress(): ?string
    {
        $export = $this->current();

        if ($export === null || $export['state'] !== 'running') {
            return null;
        }

        return sprintf('Making your zip: %d of %d PDFs.', PdfZipBuilder::items()->where('id', '<=', $export['checkpoint']['last'] ?? 0)->count(), PdfZipBuilder::items()->count());
    }

    /**
     * @since 0.23.0
     */
    public function stoppedMessage(): string
    {
        return 'This server stopped the download before it could finish.'.(config('docket.hosted') ? ' Contact support to get your PDFs.' : '');
    }
}
