@props(['currentItem' => null])

@php
    $savedViews = \App\Models\SavedView::query()->select(['id', 'name'])->orderBy('name')->get();
    $navigation = [
        ['route' => 'dashboard', 'pattern' => ['dashboard'], 'label' => 'Dashboard',
            'icon' => 'M3.75 3.75h6.75v6.75H3.75V3.75Zm9.75 0h6.75v6.75H13.5V3.75Zm-9.75 9.75h6.75v6.75H3.75V13.5Zm9.75 0h6.75v6.75H13.5V13.5Z'],
        ['route' => 'items.index', 'pattern' => ['items.index'], 'label' => 'Inbox',
            'count' => \App\Models\Item::query()->unread()->count(),
            'icon' => 'M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25'],
        ['route' => 'items.archive', 'pattern' => ['items.archive'], 'label' => 'Archive',
            'icon' => 'm20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z'],
        ['route' => 'items.favourites', 'pattern' => ['items.favourites'], 'label' => 'Favourites',
            'icon' => 'M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z'],
        ['route' => 'follow-ups.index', 'pattern' => ['follow-ups.*'], 'label' => 'Follow-ups',
            'count' => \App\Models\Item::needingFollowUp()->count(),
            'icon' => 'M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0'],
        ['route' => 'feeds.index', 'pattern' => ['feeds.*'], 'label' => 'Feeds',
            'icon' => 'M12.75 19.5v-.75a7.5 7.5 0 0 0-7.5-7.5H4.5m0-6.75h.75c7.87 0 14.25 6.38 14.25 14.25v.75M6 18.75a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z'],
        ['route' => 'trash.index', 'pattern' => ['trash.*'], 'label' => 'Trash',
            'icon' => 'm14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0'],
        ['route' => 'media.index', 'pattern' => ['media.*'], 'label' => 'Media library',
            'icon' => 'M3.75 3.75h16.5v16.5H3.75V3.75Zm0 11.25 4.5-4.5 3.75 3.75 2.25-2.25 5.25 5.25M15.75 8.25h.008v.008h-.008V8.25Z'],
        ['route' => 'tags.index', 'pattern' => ['tags.*', 'items.tagged'], 'label' => 'Tags',
            'icon' => 'M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z M6 6h.008v.008H6V6Z'],
        ['route' => 'lists.index', 'pattern' => ['lists.*'], 'label' => 'Lists',
            'icon' => 'M8.25 6.75h12m-12 5.25h12m-12 5.25h12M3.75 6.75h.008v.008H3.75V6.75Zm0 5.25h.008v.008H3.75V12Zm0 5.25h.008v.008H3.75v-.008Z'],
        ['route' => 'rules.index', 'pattern' => ['rules.*'], 'label' => 'Rules',
            'icon' => 'M3 4.5h18M6.75 12h10.5M10.5 19.5h3'],
        ['route' => 'capture.index', 'pattern' => ['capture.*'], 'label' => 'Save to Docket',
            'icon' => 'M12 4.5v15m7.5-7.5h-15'],
        ['route' => 'import.index', 'pattern' => ['import.*'], 'label' => 'Import & export',
            'icon' => 'M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3'],
        ['route' => 'settings.edit', 'pattern' => ['settings.*'], 'label' => 'Settings',
            'icon' => 'M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75'],
        ['route' => 'tools.index', 'pattern' => ['tools.*'], 'label' => 'Tools',
            'icon' => 'M21.75 6.75a4.5 4.5 0 0 1-4.5 4.5H11.31l-4.72 4.72a.75.75 0 0 1-1.06 0l-1.06-1.06a.75.75 0 0 1 0-1.06l4.72-4.72V6.75a4.5 4.5 0 0 1 4.5-4.5h1.5a.75.75 0 0 1 .75.75v1.5a.75.75 0 0 0 .75.75h1.5a.75.75 0 0 1 .75.75v1.5Z'],
        ['route' => 'status', 'pattern' => ['status'], 'label' => 'System status',
            'icon' => 'M12 6v6l4 2m6-2a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z'],
    ];

    $emailInbox = app(\App\Services\Email\EmailInbox::class);
    if ($emailInbox->available()) {
        $position = array_search('import.index', array_column($navigation, 'route'), true);
        array_splice($navigation, $position, 0, [['route' => 'email.index', 'pattern' => ['email.*'], 'label' => 'Email capture',
            'count' => $emailInbox->enabled() ? $emailInbox->pendingCount() : 0,
            'icon' => 'M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75']]);
    }

    if (config('docket.hosted')) {
        $navigation = array_values(array_filter($navigation, static fn (array $item): bool => $item['route'] !== 'status'));
    }

    $navigation = app(\App\Services\Hooks::class)->filter('docket.navigation', $navigation);

    $readerRoute = request()->routeIs('items.show') && $currentItem
        ? ($currentItem->isArchived() ? 'items.archive' : 'items.index')
        : null;
@endphp

<aside class="hidden lg:fixed lg:inset-y-0 lg:z-40 lg:flex lg:w-60 lg:flex-col bg-slate-900">
    <div class="flex h-16 shrink-0 items-center gap-3 px-5">
        <x-application-logo class="h-8 w-8" />
        <span class="text-lg font-bold tracking-tight text-white">{{ config('app.name', 'Docket') }}</span>
    </div>

    <nav aria-label="Primary" class="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto px-3 py-4">
        @foreach ($navigation as $navItem)
            @php($active = request()->routeIs(...$navItem['pattern']) || $navItem['route'] === $readerRoute)
            <x-sidebar-link :href="route($navItem['route'])" :active="$active">
                <x-slot name="icon">
                    <svg aria-hidden="true" class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $navItem['icon'] }}" />
                    </svg>
                </x-slot>
                <span class="flex-1">{{ $navItem['label'] }}</span>
                @if (! empty($navItem['count']))
                    <span class="rounded-full bg-slate-800 px-2 py-0.5 text-xs font-semibold text-slate-300">{{ $navItem['count'] }}</span>
                @endif
            </x-sidebar-link>
        @endforeach
        <x-sidebar-link :href="route('saved-views.index')" :active="request()->routeIs('saved-views.*')">
            <x-slot name="icon">
                <svg aria-hidden="true" class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 6.75h15m-15 5.25h15m-15 5.25h9" /></svg>
            </x-slot>
            <span class="flex-1">{{ __('Saved views') }}</span>
        </x-sidebar-link>
        @foreach ($savedViews as $savedView)
            <x-sidebar-link :href="route('saved-views.show', $savedView)" :active="request()->routeIs('saved-views.show') && request()->route('savedView')?->is($savedView)">
                <span class="ml-7 flex-1 truncate">{{ $savedView->name }}</span>
            </x-sidebar-link>
        @endforeach
    </nav>

    <div class="border-t border-slate-800 p-3">
        <div class="flex items-center gap-3 rounded-lg px-3 py-2">
            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-teal-700 text-sm font-semibold text-white">
                {{ mb_substr(Auth::user()->name, 0, 1) }}
            </div>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-white">{{ Auth::user()->name }}</p>
                <div class="flex items-center gap-3 text-xs text-slate-400">
                    <a href="{{ route('profile.edit') }}" class="flex h-6 items-center hover:text-white"><span class="uppercase tracking-wide">Profile</span></a>
                    <form method="POST" action="{{ route('logout') }}" class="flex" data-clears-offline>
                        @csrf
                        <button type="submit" class="flex h-6 cursor-pointer items-center hover:text-white"><span class="uppercase tracking-wide">Log out</span></button>
                    </form>
                </div>
            </div>
        </div>
        <p class="pt-2 text-center text-xs text-slate-400">Docket {{ \App\Support\Docket::VERSION }}</p>
    </div>
</aside>

<header aria-label="Application navigation" class="sticky top-0 z-40 flex h-14 items-center justify-between bg-slate-900 px-4 lg:hidden">
    <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
        <x-application-logo class="h-7 w-7" />
        <span class="text-base font-bold tracking-tight text-white">{{ config('app.name', 'Docket') }}</span>
    </a>
    <button type="button" x-ref="mobileMenuToggle" @click="mobileMenu = !mobileMenu" :aria-expanded="mobileMenu"
        aria-controls="mobile-primary-navigation" aria-label="{{ __('Toggle navigation menu') }}"
        class="cursor-pointer rounded-md p-2 text-slate-300 hover:bg-slate-800 hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-400">
        <svg aria-hidden="true" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path x-show="!mobileMenu" stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
            <path x-show="mobileMenu" x-cloak stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
        </svg>
    </button>
</header>

<div id="mobile-primary-navigation" x-show="mobileMenu" x-cloak @click.outside="mobileMenu = false" @keydown.escape.window="closeMobileMenu()"
    class="fixed inset-x-0 top-14 z-50 max-h-[calc(100vh-3.5rem)] overflow-y-auto border-b border-slate-800 bg-slate-900 px-3 pb-4 pt-2 lg:hidden">
    <nav aria-label="Mobile primary" class="flex flex-col gap-1">
        @foreach ($navigation as $navItem)
            @php($active = request()->routeIs(...$navItem['pattern']) || $navItem['route'] === $readerRoute)
            <x-sidebar-link :href="route($navItem['route'])" :active="$active" @click="mobileMenu = false">
                <x-slot name="icon">
                    <svg aria-hidden="true" class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $navItem['icon'] }}" />
                    </svg>
                </x-slot>
                <span class="flex-1">{{ $navItem['label'] }}</span>
                @if (! empty($navItem['count']))
                    <span class="rounded-full bg-slate-800 px-2 py-0.5 text-xs font-semibold text-slate-300">{{ $navItem['count'] }}</span>
                @endif
            </x-sidebar-link>
        @endforeach
        <x-sidebar-link :href="route('saved-views.index')" :active="request()->routeIs('saved-views.*')" @click="mobileMenu = false">
            <x-slot name="icon">
                <svg aria-hidden="true" class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 6.75h15m-15 5.25h15m-15 5.25h9" /></svg>
            </x-slot>
            <span class="flex-1">{{ __('Saved views') }}</span>
        </x-sidebar-link>
        @foreach ($savedViews as $savedView)
            <x-sidebar-link :href="route('saved-views.show', $savedView)" :active="request()->routeIs('saved-views.show') && request()->route('savedView')?->is($savedView)" @click="mobileMenu = false">
                <span class="ml-7 flex-1 truncate">{{ $savedView->name }}</span>
            </x-sidebar-link>
        @endforeach
    <div class="mt-3 flex items-center justify-between border-t border-slate-800 px-3 pt-3 text-sm">
        <a href="{{ route('profile.edit') }}" class="text-slate-300 hover:text-white">{{ Auth::user()->name }}</a>
        <form method="POST" action="{{ route('logout') }}" data-clears-offline>
            @csrf
            <button type="submit" class="cursor-pointer text-slate-400 hover:text-white">Log out</button>
        </form>
    </div>
    </nav>
</div>
