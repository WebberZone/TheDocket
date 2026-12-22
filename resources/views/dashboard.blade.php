<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Dashboard" :title="__('Dashboard')" :description="__('A quick look at your Inbox and saved links.')" />
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
        <x-update-notice />
        <section aria-label="{{ __('Reading overview') }}" @class(['grid gap-4 sm:grid-cols-2', 'lg:grid-cols-4' => $dueCount > 0, 'lg:grid-cols-3' => $dueCount === 0])>
            <x-dashboard-card :area="\App\Enums\Area::Inbox" :href="route('items.index')" :label="__('Inbox')" :value="$unreadCount" />
            @if ($dueCount > 0)
                <x-dashboard-card :area="\App\Enums\Area::Reminders" :href="route('follow-ups.index')" :label="__('Reminders due')" :value="$dueCount" />
            @endif
            <x-dashboard-card :area="\App\Enums\Area::Fetching" :href="route('items.index', ['fetch' => 'pending'])" :label="__('Waiting to fetch')" :value="$pendingCount" />
            @unless (config('docket.hosted'))
                <x-dashboard-card :area="\App\Enums\Area::Status" :href="route('status')" :label="__('System health')" :value="__('View status')" />
            @endunless
        </section>

        @if ($digest !== null)
            @include('dashboard.digest')
        @endif

        <section class="grid grid-cols-1 gap-8 wrap-anywhere lg:grid-cols-3">
            <div class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200 lg:col-span-2">
                <div class="mb-4 flex items-center justify-between"><x-section-heading :area="\App\Enums\Area::Inbox" :title="__('Inbox')" /><a class="text-sm font-medium text-teal-800 underline" href="{{ route('items.index') }}">View all</a></div>
                @forelse ($newestUnread as $item)
                    <a class="block border-t border-slate-100 py-3 hover:bg-slate-50" href="{{ route('items.show', $item) }}"><span class="font-medium">{{ $item->displayTitle() }}</span><span class="mt-1 block truncate text-sm text-slate-600">{{ $item->site_name ?: ($item->hasNoPage() ? $item->host() : $item->url) }}</span></a>
                @empty <x-empty-state :area="\App\Enums\Area::Inbox" :message="__('All caught up. Save a link to read it here.')" /> @endforelse
            </div>
            <div class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <div class="mb-4"><x-section-heading :area="\App\Enums\Area::Archive" :title="__('Recently opened')" /></div>
                @forelse ($recentlyRead as $item)
                    <a class="block border-t border-slate-100 py-3 hover:bg-slate-50" href="{{ route('items.show', $item) }}"><span class="font-medium">{{ $item->displayTitle() }}</span><span class="mt-1 block text-sm text-slate-600">Opened {{ $item->last_read_at?->diffForHumans() }}</span></a>
                @empty <x-empty-state :area="\App\Enums\Area::Archive" :message="__('Articles you open will appear here.')" /> @endforelse
            </div>
        </section>

        <section class="grid grid-cols-1 gap-8 wrap-anywhere lg:grid-cols-2">
            <div class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200"><div class="mb-4 flex items-center justify-between"><x-section-heading :area="\App\Enums\Area::Tags" :title="__('Your tags')" /><a class="text-sm font-medium text-teal-800 underline" href="{{ route('tags.index') }}">Manage tags</a></div>
                @forelse ($tags as $tag)<a class="mr-2 mb-2 inline-flex items-center gap-2 rounded-full bg-slate-100 px-3 py-1.5 text-sm hover:bg-teal-50" href="{{ route('items.tagged', $tag) }}">{{ $tag->name }} <span class="text-slate-500">{{ $tag->items_count }}</span></a>@empty <x-empty-state :area="\App\Enums\Area::Tags" :message="__('Tag a link and it shows up here.')" /> @endforelse
            </div>
            <div class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200"><div class="mb-4 flex items-center justify-between"><x-section-heading :area="\App\Enums\Area::Lists" :title="__('Your lists')" /><a class="text-sm font-medium text-teal-800 underline" href="{{ route('lists.index') }}">Manage lists</a></div>
                @forelse ($lists as $list)<a class="mr-2 mb-2 inline-flex items-center gap-2 rounded-full bg-slate-100 px-3 py-1.5 text-sm hover:bg-teal-50" href="{{ route('lists.show', $list) }}">{{ $list->name }} <span class="text-slate-500">{{ $list->items_count }}</span></a>@empty <x-empty-state :area="\App\Enums\Area::Lists" :message="__('Create a list to group related links.')" /> @endforelse
            </div>
        </section>

        @if ($failedCount > 0)
            <section aria-labelledby="fetch-failures-heading" class="rounded-lg border border-amber-200 bg-amber-50/50 p-5">
                <div class="mb-3 flex items-center justify-between gap-4">
                    <div>
                        <h2 id="fetch-failures-heading" class="text-base font-semibold text-slate-800">Fetch errors</h2>
                        <p class="mt-1 text-sm text-slate-600">These pages could not be fetched. Link-only pages are kept out of this list.</p>
                    </div>
                    <a class="shrink-0 text-sm font-medium text-teal-800 underline" href="{{ route('items.index', ['fetch' => 'failed']) }}">View all ({{ $failedCount }})</a>
                </div>
                @foreach ($failedItems as $item)
                    <div class="flex items-center justify-between gap-3 border-t border-amber-200 py-3">
                        <a class="min-w-0 truncate font-medium text-slate-800" href="{{ route('items.show', $item) }}">{{ $item->displayTitle() }}</a>
                        <form method="post" action="{{ route('items.retry', $item) }}">@csrf<button type="submit" class="cursor-pointer whitespace-nowrap rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-slate-50">Retry fetch</button></form>
                    </div>
                @endforeach
            </section>
        @endif
    </div>
</x-app-layout>
