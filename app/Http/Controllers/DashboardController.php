<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Enums\FetchStatus;
use App\Enums\Permission;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Services\DailyEmail;
use App\Services\Digest;
use App\Services\Features;
use App\Services\SchedulerHeartbeat;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $features = app(Features::class);
        $digest = $features->enabled(Feature::Digest) ? app(Digest::class) : null;

        return view('dashboard', [
            'digest' => $digest?->preferences(),
            'digestItems' => $digest?->picks(),
            'digestEmail' => $digest?->emailAllowed(),
            'emailHour' => $digest === null ? null : app(DailyEmail::class)->preferences()['hour'],
            'allTags' => $digest === null ? collect() : Tag::query()->orderBy('name')->get(['id', 'name']),
            'problemCount' => Gate::allows(Permission::ViewStatus->value)
                ? app(StatusController::class)->report(app(SchedulerHeartbeat::class))['problems']
                : 0,
            'dueCount' => $features->enabled(Feature::Reminders) ? Item::dueReminders()->count() : 0,
            'unreadCount' => Item::query()->unread()->count(),
            'pendingCount' => Item::query()->where('fetch_status', FetchStatus::Pending)->count(),
            'failedCount' => Item::query()->where('fetch_status', FetchStatus::Failed)->count(),
            'failedItems' => Item::query()->withoutBodies()->where('fetch_status', FetchStatus::Failed)->latest('updated_at')->limit(5)->get(),
            'newestUnread' => Item::query()->withoutBodies()->unread()->latest('added_at')->limit(5)->get(),
            'recentlyRead' => Item::query()->withoutBodies()->whereNotNull('last_read_at')->latest('last_read_at')->limit(5)->get(),
            'tags' => Tag::query()->withItemsCount()->orderByDesc('items_count')->orderBy('name')->limit(8)->get(),
            'lists' => ReadingList::query()->withCount('items')->orderBy('name')->limit(8)->get(),
        ]);
    }
}
