@php($version = config('docket.hosted') || ! auth()->user()?->can('install-updates') || ! auth()->user()->can('run-tools') ? null : app(\App\Services\GitHubReleaseUpdater::class)->availableVersion())

{{-- Shown when the daily check, or Check for updates on Tools, found a newer stable release. --}}
@if ($version !== null)
    <div {{ $attributes->class('flex flex-wrap items-center justify-between gap-3 rounded-lg border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900') }} role="status">
        <p>{{ __('Docket :version is available. You have :current.', ['version' => $version, 'current' => \App\Support\Docket::VERSION]) }}</p>
        <a href="{{ route('tools.index') }}" class="font-semibold underline underline-offset-2">{{ __('View the update') }}</a>
    </div>
@endif
