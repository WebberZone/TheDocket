<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Dashboard" :title="__('Dashboard')" :description="__('A quick look at your Inbox and saved links.')" />
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-4 px-4 py-8 sm:px-6 lg:px-8">
        <x-update-notice />
        @php($cards = 2 + ($dueCount > 0 ? 1 : 0) + (auth()->user()->can('view-status') ? 1 : 0))
        <section aria-label="{{ __('Reading overview') }}" @class(['grid gap-4 sm:grid-cols-2', 'lg:grid-cols-4' => $cards === 4, 'lg:grid-cols-3' => $cards === 3, 'lg:grid-cols-2' => $cards === 2])>
            <x-dashboard-card :area="\App\Enums\Area::Inbox" :href="route('items.index')" :label="__('Inbox')" :value="$unreadCount" />
            @if ($dueCount > 0)
                <x-dashboard-card :area="\App\Enums\Area::Reminders" :href="route('reminders.index')" :label="__('Reminders due')" :value="$dueCount" />
            @endif
            <x-dashboard-card :area="\App\Enums\Area::Fetching" :href="route('items.index', ['fetch' => 'pending'])" :label="__('Waiting to fetch')" :value="$pendingCount" />
            @can('view-status')
                <x-dashboard-card :area="\App\Enums\Area::Status" :href="route('status')" :label="__('System health')" :value="$problemCount === 0 ? __('OK') : trans_choice(':count problem|:count problems', $problemCount)" />
            @endcan
        </section>

        {{-- Two equal columns; the cells of a row share its height. --}}
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @if ($digest !== null)
                @include('dashboard.digest')
            @endif

            <x-dashboard-panel :area="\App\Enums\Area::Inbox" heading-id="inbox-title" :title="__('Inbox')" :href="route('items.index')" :link="__('View all')">
                @forelse ($newestUnread as $item)
                    <x-dashboard-row :href="route('items.show', $item)" :title="$item->displayTitle()">{{ $item->sourceName() }}</x-dashboard-row>
                @empty
                    <x-empty-state :area="\App\Enums\Area::Inbox" :message="__('All caught up. Save a link to read it here.')" />
                @endforelse
            </x-dashboard-panel>

            <x-dashboard-panel :area="\App\Enums\Area::RecentlyOpened" heading-id="recent-title" :title="__('Recently opened')">
                @forelse ($recentlyRead as $item)
                    <x-dashboard-row :href="route('items.show', $item)" :title="$item->displayTitle()">{{ __('Opened :when', ['when' => $item->last_read_at?->diffForHumans()]) }}</x-dashboard-row>
                @empty
                    <x-empty-state :area="\App\Enums\Area::RecentlyOpened" :message="__('Articles you open will appear here.')" />
                @endforelse
            </x-dashboard-panel>

            {{-- With the digest these two share one cell; without it each takes its own. --}}
            <div @class(['contents' => $digest === null, 'flex min-w-0 flex-col gap-4' => $digest !== null])>
                <x-dashboard-panel :area="\App\Enums\Area::Tags" class="flex-1" heading-id="tags-title" :title="__('Your tags')" :href="route('tags.index')" :link="__('Manage tags')">
                    @forelse ($tags as $tag)
                        <a class="mb-2 mr-2 inline-flex items-center gap-2 rounded-full bg-slate-100 px-3 py-1.5 text-sm hover:bg-teal-50" href="{{ route('items.tagged', $tag) }}">{{ $tag->name }} <span class="text-slate-500">{{ $tag->items_count }}</span></a>
                    @empty
                        <x-empty-state :area="\App\Enums\Area::Tags" :message="__('Tag a link and it shows up here.')" />
                    @endforelse
                </x-dashboard-panel>
                <x-dashboard-panel :area="\App\Enums\Area::Lists" class="flex-1" heading-id="lists-title" :title="__('Your lists')" :href="route('lists.index')" :link="__('Manage lists')">
                    @forelse ($lists as $list)
                        <a class="mb-2 mr-2 inline-flex items-center gap-2 rounded-full bg-slate-100 px-3 py-1.5 text-sm hover:bg-teal-50" href="{{ route('lists.show', $list) }}">{{ $list->name }} <span class="text-slate-500">{{ $list->items_count }}</span></a>
                    @empty
                        <x-empty-state :area="\App\Enums\Area::Lists" :message="__('Create a list to group related links.')" />
                    @endforelse
                </x-dashboard-panel>
            </div>
        </div>

        @if ($failedCount > 0)
            <section aria-labelledby="fetch-failures-heading" class="rounded-lg border border-amber-200 bg-amber-50/50 p-5">
                <div class="mb-3 flex items-center justify-between gap-4">
                    <div>
                        <h2 id="fetch-failures-heading" class="text-base font-semibold text-slate-800">Fetch errors</h2>
                        <p class="mt-1 text-sm text-slate-600">These pages could not be fetched. Link-only pages are kept out of this list.</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-4">
                        @can('run-tools')
                            <form method="post" action="{{ route('tools.run', 'refetch') }}" data-confirm="{{ __('Try fetching every failed or waiting link again?') }}">
                                @csrf
                                <button type="submit" class="text-sm font-medium text-teal-800 underline">{{ __('Retry all') }}</button>
                            </form>
                        @endcan
                        <a class="text-sm font-medium text-teal-800 underline" href="{{ route('items.index', ['fetch' => 'failed']) }}">View all ({{ $failedCount }})</a>
                    </div>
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
