<x-settings-layout :section="$section">
<div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
    <div class="max-w-xl">
        <section>
            <header>
                <h2 class="text-lg font-medium text-slate-900">{{ __($section->label()) }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __($section->description()) }}</p>
            </header>

            @include('settings.partials.fields', ['fields' => $fields])
        </section>
    </div>
</div>
</x-settings-layout>
