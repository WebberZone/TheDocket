<?php

namespace App\Enums;

use App\Services\Import\BookmarksConverter;
use App\Services\Import\CsvConverter;
use App\Services\Import\ImportConverter;
use App\Services\Import\KarakeepConverter;
use App\Services\Import\LinkwardenConverter;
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
    case Karakeep = 'karakeep';
    case Linkwarden = 'linkwarden';

    /**
     * @since 0.22.0
     *
     * @return ImportConverter|null null for Docket's own export, which is
     *                              restored rather than turned into rows
     */
    public function converter(): ?ImportConverter
    {
        $class = match ($this) {
            self::DocketJson => null,
            self::Bookmarks => BookmarksConverter::class,
            self::Csv => CsvConverter::class,
            self::Wallabag => WallabagConverter::class,
            self::Omnivore => OmnivoreConverter::class,
            self::Karakeep => KarakeepConverter::class,
            self::Linkwarden => LinkwardenConverter::class,
        };

        return $class === null ? null : app($class);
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
