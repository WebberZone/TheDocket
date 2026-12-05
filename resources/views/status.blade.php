<x-app-layout>
    <x-slot name="header"><h1 class="text-2xl font-semibold text-slate-900">System status</h1><p class="mt-1 text-sm text-slate-600">Private checks for this Docket installation. No saved page content is shown.</p></x-slot>
    <div class="mx-auto max-w-4xl space-y-4 px-4 py-8 sm:px-6 lg:px-8">
        @foreach ($checks as $check)
            <section class="flex flex-col gap-2 rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="font-semibold text-slate-900">{{ $check['label'] }}</h2>
                <div class="flex items-center gap-3"><span @class(['rounded-full px-2.5 py-1 text-xs font-semibold', 'bg-emerald-100 text-emerald-900' => $check['state'] === 'ok', 'bg-amber-100 text-amber-900' => $check['state'] === 'unknown', 'bg-rose-100 text-rose-900' => $check['state'] === 'error'])>{{ ucfirst($check['state']) }}</span><p class="text-sm text-slate-600">{{ $check['detail'] }}</p></div>
            </section>
        @endforeach
        <p class="text-sm text-slate-600">For maintenance actions and backup listings, visit <a class="font-medium text-teal-800 underline" href="{{ route('tools.index') }}">Tools</a>.</p>
    </div>
</x-app-layout>
