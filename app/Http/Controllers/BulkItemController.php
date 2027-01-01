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
        'list' => 'Add to list',
        'retry' => 'Fetch again',
        'delete' => 'Delete',
    ];

    public function __invoke(Request $request): RedirectResponse
    {
        // "Select all" sends the other pages' links as one field, clear of PHP's input limit.
        if (is_string($more = $request->input('more')) && $more !== '') {
            $request->merge(['ids' => array_values(array_unique([...(array) $request->input('ids', []), ...explode(',', $more)]))]);
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['integer'],
            'tags' => ['nullable', 'string', 'max:1000', 'required_if:action,tag'],
            'list_id' => ['nullable', 'integer', 'exists:reading_lists,id', 'required_if:action,list'],
        ], [
            'list_id.required_if' => 'Choose a list.',
            'ids.required' => 'Tick at least one item first.',
            'tags.required_if' => 'Enter the tags to add.',
        ]);

        $tags = Tag::parseList($data['tags'] ?? null);
        $count = 0;
        $trashed = [];
        $archived = [];
        $spacing = max(0, (int) settings('import.spacing_seconds'));

        // In batches, without the article bodies: a thousand ticked items
        // must not mean a thousand full articles in memory at once.
        Item::query()
            ->withoutBodies()
            ->whereIn('items.id', $data['ids'])
            ->chunkById(100, function ($items) use ($data, $tags, $spacing, &$count, &$trashed, &$archived): void {
                foreach ($items as $item) {
                    $count++;

                    switch ($data['action']) {
                        case 'archive':
                            if (! $item->isArchived()) {
                                $archived[] = $item->id;
                            }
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
                        case 'list':
                            $item->readingLists()->syncWithoutDetaching([(int) $data['list_id']]);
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

        $status = trans_choice(match ($data['action']) {
            'archive' => ':count link archived.|:count links archived.',
            'unarchive' => ':count link moved to the Inbox.|:count links moved to the Inbox.',
            'favourite' => ':count link added to favorites.|:count links added to favorites.',
            'unfavourite' => ':count link removed from favorites.|:count links removed from favorites.',
            'tag' => 'Tags added to :count link.|Tags added to :count links.',
            'list' => ':count link added to the list.|:count links added to the list.',
            'retry' => 'Fetching :count link again.|Fetching :count links again.',
            default => ':count link moved to Trash.|:count links moved to Trash.',
        }, $count);

        $runsServer = ! config('docket.hosted') && $request->user()->can('manage-server');

        if ($data['action'] === 'retry' && config('queue.default') === 'sync' && $runsServer) {
            $status .= ' Fetching is deferred: this server runs background jobs immediately (QUEUE_CONNECTION=sync), so they wait on the database queue until a queue worker runs. Set QUEUE_CONNECTION=database and set up the cron line or cron URL from Admin settings, Server.';
        } elseif ($data['action'] === 'retry' && $runsServer && ! app(SchedulerHeartbeat::class)->isHealthy()) {
            $status .= ' The scheduler is not running, so they will be fetched once it is. See Status for details.';
        }

        $response = back()->with('status', $status);

        if ($archived !== []) {
            $response = $response->with('undo_archive', $archived);
        }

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
