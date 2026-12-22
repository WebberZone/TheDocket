@props(['section'])

<x-app-layout>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-slate-800 leading-tight">
            {{ __('Settings') }}
        </h1>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <nav aria-label="{{ __('Settings sections') }}" class="overflow-x-auto border-b border-slate-200">
                <ul class="-mb-px flex gap-x-6 whitespace-nowrap">
                    @foreach (\App\Enums\SettingsSection::available() as $tab)
                        <li>
                            <x-nav-link :href="route('settings.show', $tab)" :active="$tab === $section" class="pb-3 pt-2" :aria-current="$tab === $section ? 'page' : null">
                                {{ __($tab->label()) }}
                            </x-nav-link>
                        </li>
                    @endforeach
                    @if (app(\App\Services\Email\EmailInbox::class)->available())
                        <li>
                            <x-nav-link :href="route('email.index')" class="pb-3 pt-2">{{ __('Email capture') }}</x-nav-link>
                        </li>
                    @endif
                </ul>
            </nav>

            <div class="space-y-6">
                {{ $slot }}
            </div>
        </div>
    </div>
</x-app-layout>
