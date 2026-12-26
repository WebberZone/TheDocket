@php
    $allowed = ! config('docket.hosted') && auth()->user()?->can('install-updates') && auth()->user()->can('run-tools');
    $progress = app(\App\Services\UpdateProgress::class);
    $installing = $allowed && $progress->isActive() ? ($progress->read()['version'] ?? null) : null;
    $version = $allowed ? app(\App\Services\GitHubReleaseUpdater::class)->availableVersion() : null;
@endphp

{{-- Shown while an update is being installed, or when the daily check or Check for updates on Tools found a newer stable release. --}}
@if ($installing !== null || $version !== null)
    <div {{ $attributes->class('flex flex-wrap items-center justify-between gap-3 rounded-lg border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900') }} role="status">
        @if ($installing !== null)
            <p>{{ __('Docket :version is being installed.', ['version' => $installing]) }}</p>
            <a href="{{ route('tools.updates.progress', [], false) }}" class="font-semibold underline underline-offset-2">{{ __('View progress') }}</a>
        @else
            <p>{{ __('Docket :version is available. You have :current.', ['version' => $version, 'current' => \App\Support\Docket::VERSION]) }}</p>
            <form method="post" action="{{ route('tools.updates.check', [], false) }}">
                @csrf
                <button type="submit" class="font-semibold underline underline-offset-2">{{ __('View the update') }}</button>
            </form>
        @endif
    </div>
@endif
