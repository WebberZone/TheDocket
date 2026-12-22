<?php

namespace App\Enums;

use App\Services\Import\BookmarksConverter;
use App\Services\Import\CsvConverter;
use App\Services\Import\DocketJsonConverter;
use App\Services\Import\ImportConverter;
use App\Services\Import\OmnivoreConverter;
use App\Services\Import\WallabagConverter;

/**
 * Uploads that are turned into import rows first. Pocket's CSV and ZIP are
 * read as they are and have no case here.
 *
 * @since 0.22.0
 */
enum ImportFormat: string
{
    case DocketJson = 'docket-json';
    case Bookmarks = 'bookmarks';
    case Csv = 'csv';
    case Wallabag = 'wallabag';
    case Omnivore = 'omnivore';

    /**
     * @since 0.22.0
     */
    public function converter(): ImportConverter
    {
        return app(match ($this) {
            self::DocketJson => DocketJsonConverter::class,
            self::Bookmarks => BookmarksConverter::class,
            self::Csv => CsvConverter::class,
            self::Wallabag => WallabagConverter::class,
            self::Omnivore => OmnivoreConverter::class,
        });
    }

    /**
     * Whether uploads of this kind get the larger size cap.
     *
     * @since 0.22.0
     */
    public function large(): bool
    {
        return $this !== self::Csv;
    }
}
