<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Status" :title="__('System status')" :description="__('Private checks for this :app installation. No saved page content is shown.')" />
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
        <x-update-notice />
        <section @class([
            'rounded-xl border p-5 shadow-sm sm:p-6',
            'border-emerald-200 bg-emerald-50' => $overallHealthy,
            'border-rose-200 bg-rose-50' => ! $overallHealthy,
        ]) aria-labelledby="overall-status-heading">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 id="overall-status-heading" class="text-lg font-semibold text-slate-900">{{ $overallHealthy ? __('Operational') : __('Needs attention') }}</h2>
                    <p class="mt-1 text-sm text-slate-700">{{ $overallHealthy ? __('All required checks are passing.') : __('One or more required checks need attention.') }}</p>
                </div>
                <p class="text-sm text-slate-600">{{ __('Last checked :time', ['time' => $lastChecked]) }}</p>
            </div>
        </section>

        <section aria-labelledby="installation-details-heading">
            <h2 id="installation-details-heading" class="mb-3 text-lg font-semibold text-slate-900">{{ __('Installation details') }}</h2>
            <dl class="grid gap-px overflow-hidden rounded-lg bg-slate-200 ring-1 ring-slate-200 sm:grid-cols-2">
                @foreach ($details as $detail)
                    <div class="bg-white p-4">
                        <dt class="text-sm text-slate-600">{{ $detail['label'] }}</dt>
                        <dd class="mt-1 break-words font-medium text-slate-900">{{ $detail['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section aria-labelledby="service-checks-heading">
            <h2 id="service-checks-heading" class="mb-3 text-lg font-semibold text-slate-900">{{ __('Service checks') }}</h2>
            <div class="space-y-3">
                @foreach ($checks as $check)
                    <div class="flex flex-col gap-2 rounded-lg bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:flex-row sm:items-center sm:justify-between">
                        <h3 class="font-medium text-slate-900">{{ $check['label'] }}</h3>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span @class([
                                'rounded-full px-2.5 py-1 text-xs font-semibold',
                                'bg-emerald-100 text-emerald-900' => $check['state'] === 'ok',
                                'bg-amber-100 text-amber-900' => $check['state'] === 'unknown',
                                'bg-rose-100 text-rose-900' => $check['state'] === 'error',
                            ])>{{ ucfirst($check['state']) }}</span>
                            <p class="text-sm text-slate-600">{{ $check['detail'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="runtime-requirements-heading">
            <h2 id="runtime-requirements-heading" class="mb-3 text-lg font-semibold text-slate-900">{{ __('Runtime requirements') }}</h2>
            <div class="space-y-2 rounded-lg bg-white p-4 shadow-sm ring-1 ring-slate-200">
                @foreach ($requirements as $requirement)
                    <div class="flex flex-col gap-2 border-b border-slate-100 py-3 last:border-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h3 class="text-sm font-medium text-slate-900">{{ $requirement['label'] }}</h3>
                            @if ($requirement['state'] !== 'ok')
                                <p class="mt-1 text-sm text-slate-600">{{ $requirement['detail'] }}</p>
                            @endif
                        </div>
                        <span @class([
                            'w-fit shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold',
                            'bg-emerald-100 text-emerald-900' => $requirement['state'] === 'ok',
                            'bg-amber-100 text-amber-900' => $requirement['state'] === 'unknown',
                            'bg-rose-100 text-rose-900' => $requirement['state'] === 'error',
                        ])>{{ $requirement['state'] === 'ok' ? __('Available') : ($requirement['state'] === 'unknown' ? __('Optional') : __('Missing')) }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        @can('run-tools')
            <p class="text-sm text-slate-600">{{ __('For maintenance actions, visit') }} <a class="font-medium text-teal-800 underline" href="{{ route('tools.index') }}">{{ __('Tools') }}</a>.</p>
        @endcan
    </div>
</x-app-layout>
