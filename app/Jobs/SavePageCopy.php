<?php

namespace App\Jobs;

use App\Models\Item;
use App\Services\PageCopies\PageCopies;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Keep a copy of an item's original page.
 *
 * @since 0.22.0
 */
class SavePageCopy implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Item $item) {}

    /**
     * @since 0.22.0
     */
    public function handle(PageCopies $copies): void
    {
        @set_time_limit($this->timeout);
        ignore_user_abort(true);

        $copies->save($this->item);
    }
}
