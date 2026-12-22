<?php

namespace App\Http\Controllers;

use App\Enums\FetchStatus;
use App\Models\Item;
use App\Models\ReadingList;
use App\Models\Tag;
use App\Services\Digest;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $digest = app(Digest::class);

        return view('dashboard', [
            'digest' => $digest->preferences(),
            'digestItems' => $digest->picks(),
            'digestEmail' => $digest->emailAllowed(),
            'allTags' => Tag::query()->orderBy('name')->get(['id', 'name']),
            'unreadCount' => Item::query()->unread()->count(),
            'pendingCount' => Item::query()->where('fetch_status', FetchStatus::Pending)->count(),
            'failedCount' => Item::query()->where('fetch_status', FetchStatus::Failed)->count(),
            'failedItems' => Item::query()->withoutBodies()->where('fetch_status', FetchStatus::Failed)->latest('updated_at')->limit(5)->get(),
            'newestUnread' => Item::query()->withoutBodies()->unread()->latest('added_at')->limit(5)->get(),
            'recentlyRead' => Item::query()->withoutBodies()->whereNotNull('last_read_at')->latest('last_read_at')->limit(5)->get(),
            'tags' => Tag::query()->withCount('items')->orderByDesc('items_count')->orderBy('name')->limit(8)->get(),
            'lists' => ReadingList::query()->withCount('items')->orderBy('name')->limit(8)->get(),
        ]);
    }
}
