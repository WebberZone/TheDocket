@props(['currentItem' => null])

@php
    $navigation = app(\App\Support\Navigation::class)->groups($currentItem);
@endphp

<aside class="docket-menu hidden lg:fixed lg:inset-y-0 lg:z-40 lg:flex lg:w-60 lg:flex-col bg-(--docket-menu)">
    <div class="flex h-14 shrink-0 items-center gap-3 px-5">
        @if ($wordmark = \App\Support\Branding::wordmark('menu'))
            <img src="{{ $wordmark }}" alt="{{ \App\Support\Branding::name() }}" class="h-8 max-w-full object-contain object-left">
        @else
            <x-application-logo place="menu" class="h-8 w-8 shrink-0" />
            <span class="truncate text-lg font-bold tracking-tight text-white">{{ \App\Support\Branding::name() }}</span>
        @endif
    </div>

    <nav aria-label="Primary" class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
        @include('layouts.partials.menu')
    </nav>

    <div class="border-t border-white/10 p-2">
        <div class="flex items-center gap-3 rounded-lg px-3">
            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-teal-700 text-sm font-semibold text-white">
                {{ mb_substr(Auth::user()->name, 0, 1) }}
            </div>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-white">{{ Auth::user()->name }}</p>
                <div class="flex items-center gap-3 text-xs text-slate-400">
                    <a href="{{ route('profile.edit') }}" class="flex h-6 items-center hover:text-white"><span class="uppercase tracking-wide">Profile</span></a>
                    <form method="POST" action="{{ route('logout') }}" class="flex" data-clears-offline>
                        @csrf
                        <button type="submit" class="flex h-6 cursor-pointer items-center whitespace-nowrap hover:text-white"><span class="uppercase tracking-wide">Log out</span></button>
                    </form>
                    <span class="ml-auto"><span class="sr-only">{{ \App\Support\Branding::name() }} </span>{{ \App\Support\Docket::VERSION }}</span>
                </div>
            </div>
        </div>
    </div>
</aside>

<header aria-label="Application navigation" class="docket-menu sticky top-0 z-40 flex h-14 items-center justify-between bg-(--docket-menu) px-4 lg:hidden">
    <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-2.5">
        @if ($wordmark)
            <img src="{{ $wordmark }}" alt="{{ \App\Support\Branding::name() }}" class="h-7 max-w-full object-contain object-left">
        @else
            <x-application-logo place="menu" class="h-7 w-7 shrink-0" />
            <span class="truncate text-base font-bold tracking-tight text-white">{{ \App\Support\Branding::name() }}</span>
        @endif
    </a>
    <button type="button" x-ref="mobileMenuToggle" @click="mobileMenu = !mobileMenu" :aria-expanded="mobileMenu"
        aria-controls="mobile-primary-navigation" aria-label="{{ __('Toggle navigation menu') }}"
        class="cursor-pointer rounded-md p-2 text-slate-300 hover:bg-white/10 hover:text-white">
        <x-icon name="bars-3" class="h-6 w-6" x-show="!mobileMenu" />
        <x-icon name="x-mark" class="h-6 w-6" x-show="mobileMenu" x-cloak />
    </button>
</header>

<div id="mobile-primary-navigation" x-show="mobileMenu" x-cloak @click.outside="mobileMenu = false" @keydown.escape.window="closeMobileMenu()"
    class="docket-menu fixed inset-x-0 top-14 z-50 max-h-[calc(100vh-3.5rem)] overflow-y-auto border-b border-white/10 bg-(--docket-menu) px-3 pb-4 pt-2 lg:hidden">
    <nav aria-label="Mobile primary">
        @include('layouts.partials.menu')
        <div class="mt-3 flex items-center justify-between border-t border-white/10 px-3 pt-3 text-sm">
            <a href="{{ route('profile.edit') }}" class="text-slate-300 hover:text-white">{{ Auth::user()->name }}</a>
            <form method="POST" action="{{ route('logout') }}" data-clears-offline>
                @csrf
                <button type="submit" class="cursor-pointer text-slate-400 hover:text-white">Log out</button>
            </form>
        </div>
    </nav>
</div>
