<?php

namespace App\Http\Controllers;

use App\Enums\FetchStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\Tag;
use App\Services\SchedulerHeartbeat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Bulk actions on the items ticked in a list.
 */
class BulkItemController extends Controller
{
    public const ACTIONS = [
        'archive' => 'Archive',
        'unarchive' => 'Move to Inbox',
        'favourite' => 'Favorite',
        'unfavourite' => 'Unfavorite',
        'tag' => 'Add tags',
        'retry' => 'Fetch again',
        'delete' => 'Delete',
    ];

    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['integer'],
            'tags' => ['nullable', 'string', 'max:1000', 'required_if:action,tag'],
        ], [
            'ids.required' => 'Tick at least one item first.',
            'tags.required_if' => 'Enter the tags to add.',
        ]);

        $tags = Tag::parseList($data['tags'] ?? null);
        $count = 0;
        $trashed = [];
        $spacing = max(0, (int) settings('import.spacing_seconds'));

        // In batches, without the article bodies: a thousand ticked items
        // must not mean a thousand full articles in memory at once.
        Item::query()
            ->withoutBodies()
            ->whereIn('items.id', $data['ids'])
            ->chunkById(100, function ($items) use ($data, $tags, $spacing, &$count, &$trashed): void {
                foreach ($items as $item) {
                    $count++;

                    switch ($data['action']) {
                        case 'archive':
                            $item->archive();
                            break;
                        case 'unarchive':
                            $item->unarchive();
                            break;
                        case 'favourite':
                            $item->setFavourite(true);
                            break;
                        case 'unfavourite':
                            $item->setFavourite(false);
                            break;
                        case 'tag':
                            $item->attachTagNames($tags);
                            break;
                        case 'retry':
                            $this->retry($item, ($count - 1) * $spacing);
                            break;
                        case 'delete':
                            $item->delete();
                            $trashed[] = $item->id;
                            break;
                    }
                }
            }, 'items.id', 'id');

        $status = sprintf(
            '%s: %d %s.',
            $data['action'] === 'delete' ? 'Moved to Trash' : self::ACTIONS[$data['action']],
            $count,
            $count === 1 ? 'item' : 'items'
        );

        $runsServer = ! config('docket.hosted') && $request->user()->can('manage-server');

        if ($data['action'] === 'retry' && config('queue.default') === 'sync' && $runsServer) {
            $status .= ' Fetching is deferred: this server runs background jobs immediately (QUEUE_CONNECTION=sync), so they wait on the database queue until a queue worker runs. Set QUEUE_CONNECTION=database and set up the cron line or cron URL from Admin settings, Server.';
        } elseif ($data['action'] === 'retry' && $runsServer && ! app(SchedulerHeartbeat::class)->isHealthy()) {
            $status .= ' The scheduler is not running, so they will be fetched once it is. See Status for details.';
        }

        $response = back()->with('status', $status);

        return $trashed === [] ? $response : $response->with('undo', $trashed);
    }

    /**
     * Queue a fresh fetch. Like the Pocket import and docket:refetch, this
     * is bulk work, so it always goes on the queue, spaced apart, rather
     * than through FetchDispatcher: with no working cron that would run up
     * to a thousand fetches one after another in the web request that
     * asked for them.
     */
    protected function retry(Item $item, int $delaySeconds): void
    {
        // On the sync queue a "queued" fetch runs at once and ignores the
        // delay, so a large selection would be fetched one by one inside
        // this request. Those fetches wait on the database queue instead,
        // written with the item's reset so neither is saved without the
        // other.
        $connection = config('queue.default') === 'sync' ? 'database' : null;

        DB::transaction(function () use ($item, $delaySeconds, $connection): void {
            $item->forceFill([
                'fetch_status' => FetchStatus::Pending,
                'fetch_error' => null,
                'fetch_attempts' => 0,
            ])->save();

            FetchItemContent::dispatch($item)
                ->onConnection($connection)
                ->delay(now()->addSeconds($delaySeconds));
        });
    }
}
