<x-settings-layout :section="$section">
<div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
    <div>
        <section>
            <header>
                <h2 class="text-lg font-medium text-slate-900">{{ __($section->label()) }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __($section->description()) }}</p>
            </header>

            @include('settings.partials.fields', ['fields' => $fields])
        </section>
    </div>
</div>

<div class="mt-6 p-4 sm:p-8 bg-white shadow sm:rounded-lg">
    <section>
        <header>
            <h2 class="text-lg font-medium text-slate-900">{{ __('Theme') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('Colors for every screen, the reader included. System follows your device. Saved in this browser.') }}</p>
        </header>
        <x-theme-picker class="mt-4" />
    </section>
</div>
</x-settings-layout>
