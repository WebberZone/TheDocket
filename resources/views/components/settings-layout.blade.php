@props(['section'])

@php($groups = collect(\App\Enums\SettingsSection::available())->filter(fn (\App\Enums\SettingsSection $tab): bool => $tab->isAdmin() === $section->isAdmin())->groupBy(fn (\App\Enums\SettingsSection $tab): string => $tab->group()))

<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Settings" :title="$section->isAdmin() ? __('Admin settings') : __('Settings')" :guide="\App\Support\Guide::PAGES['settings.'.$section->value] ?? null" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:grid lg:grid-cols-[12rem_minmax(0,1fr)] lg:gap-8 lg:px-8">
            {{-- One list: wrapped rows on a small screen, a column beside the page on a large one. --}}
            <nav aria-label="{{ $section->isAdmin() ? __('Admin settings sections') : __('Settings sections') }}" class="relative mb-6 flex gap-1 overflow-x-auto pb-1 lg:mb-0 lg:block lg:space-y-5 lg:overflow-visible lg:pb-0">
                @foreach ($groups as $group => $tabs)
                    <div class="shrink-0">
                        <h2 class="max-lg:sr-only px-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __($group) }}</h2>
                        <ul class="flex gap-1 whitespace-nowrap lg:mt-1 lg:flex-col">
                            @foreach ($tabs as $tab)
                                <li>
                                    <a href="{{ route('settings.show', $tab) }}" @if ($tab === $section) aria-current="page" @endif
                                        @class(['block rounded-md px-2 py-1.5 text-sm font-medium focus-visible:outline-2 focus-visible:outline-teal-700',
                                            'bg-teal-50 text-teal-900' => $tab === $section, 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' => $tab !== $section])>
                                        {{ __($tab->label()) }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>

            <div class="min-w-0 space-y-6">
                {{ $slot }}
            </div>
        </div>
    </div>
</x-app-layout>
