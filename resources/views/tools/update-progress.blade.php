<x-app-layout>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-slate-800 leading-tight">
            {{ __('Updating Docket') }}
        </h1>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <section
                aria-labelledby="update-progress-heading"
                class="p-4 sm:p-8 bg-white shadow sm:rounded-lg"
                data-update-progress="{{ $statusUrl }}"
                data-update-page="{{ $pageUrl }}"
                data-update-start="{{ $startUrl }}"
                data-update-finish="{{ $finishUrl }}"
                data-update-finished="{{ $finishedUrl }}"
            >
                <h2 id="update-progress-heading" class="text-lg font-medium text-slate-900">{{ __('Installing Docket :version', ['version' => $run['version']]) }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __('Keep this page open. Docket is unavailable for a short while in the middle of the update and comes back by itself.') }}</p>

                <ol class="mt-6 divide-y divide-slate-100" data-update-steps>
                    @foreach ($run['steps'] as $step)
                        <li class="flex items-center gap-3 py-3 text-sm" data-update-step="{{ $step['key'] }}" data-status="{{ $step['status'] }}">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center" aria-hidden="true">
                                <span data-icon="pending" class="h-2.5 w-2.5 rounded-full bg-slate-300 @if ($step['status'] !== 'pending') hidden @endif"></span>
                                <span data-icon="running" class="h-4 w-4 animate-spin rounded-full border-2 border-teal-600 border-t-transparent @if ($step['status'] !== 'running') hidden @endif"></span>
                                <span data-icon="done" class="text-base font-semibold text-emerald-700 @if ($step['status'] !== 'done') hidden @endif">✓</span>
                                <span data-icon="failed" class="text-base font-semibold text-red-700 @if ($step['status'] !== 'failed') hidden @endif">✕</span>
                            </span>
                            <span class="text-slate-700" data-label>{{ __($step['label']) }}</span>
                            <span class="sr-only" data-status-text>{{ $step['status'] }}</span>
                        </li>
                    @endforeach
                </ol>

                <p class="mt-4 hidden text-sm text-slate-600" role="status" data-update-wait>{{ __('Waiting for Docket to answer…') }}</p>

                <div class="mt-4 hidden rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900" role="status" data-update-done>
                    {{ __('Docket is updated. Taking you back to Tools…') }}
                </div>

                <div class="mt-4 hidden rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-900" role="alert" data-update-failed>
                    <p class="font-medium">{{ __('The update did not finish.') }}</p>
                    <p class="mt-1 break-words" data-update-error></p>
                    <p class="mt-1 hidden" data-update-rollback="restored">{{ __('Docket put the previous version back and is running normally.') }}</p>
                    <p class="mt-1 hidden" data-update-rollback="none">{{ __('Nothing was changed.') }}</p>
                    <p class="mt-3"><a class="font-medium underline" href="{{ $finishedUrl }}">{{ __('Back to Tools') }}</a></p>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
