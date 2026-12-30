<?php

namespace App\Services;

use App\Enums\FetchStatus;
use App\Models\Item;

final class SaveResult
{
    public function __construct(
        public readonly Item $item,
        public readonly bool $created,
    ) {}

    public function message(): string
    {
        if (! $this->created) {
            return 'Already saved; moved it back to the top of your list.';
        }

        // Without a queue the fetch has already run by now.
        return match ($this->item->fresh()?->fetch_status) {
            FetchStatus::Failed => 'Saved your link, but the article could not be fetched.',
            FetchStatus::Fetched, FetchStatus::NoArticle => 'Saved.',
            default => 'Saved. The article is being fetched.',
        };
    }
}
