<?php

namespace App\Enums;

use App\Services\Import\DocketJsonConverter;
use App\Services\Import\ImportConverter;

/**
 * Uploads that are turned into import rows first. Pocket's CSV and ZIP are
 * read as they are and have no case here.
 *
 * @since 0.22.0
 */
enum ImportFormat: string
{
    case DocketJson = 'docket-json';

    /**
     * @since 0.22.0
     */
    public function converter(): ImportConverter
    {
        return app(match ($this) {
            self::DocketJson => DocketJsonConverter::class,
        });
    }

    /**
     * Whether uploads of this kind get the larger size cap.
     *
     * @since 0.22.0
     */
    public function large(): bool
    {
        return true;
    }
}
