<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full {{ \App\Support\Theme::htmlClass() }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@stack('page-title'){{ \App\Support\Branding::name() }}</title>

    @include('partials.pwa')
    @stack('head')

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.brand-styles')
</head>

<body class="h-full font-sans antialiased bg-slate-100 text-slate-900" @include('partials.tag-picker-text')>
    <a href="#main-content" class="sr-only fixed left-4 top-4 z-50 rounded-md bg-white px-4 py-3 font-semibold text-slate-900 shadow focus:not-sr-only focus:fixed focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-teal-700">{{ __('Skip to main content') }}</a>
    <div x-data="navigation" class="min-h-full">
        <x-app-navigation />

        {{-- Main column --}}
        {{-- Room below, so neither round button covers the pagination. --}}
        <div class="pb-36 lg:pl-60">
            @isset($header)
                <header class="border-b border-slate-200 bg-white">
                    <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main id="main-content" tabindex="-1">
                @php(app(\App\Services\Hooks::class)->action('docket.layout.notices'))
                {{-- Every-page warning only when backups would silently
                     rot: without an off-site bucket configured, the
                     Settings page carries the notice instead. --}}
                @php($backupsAtRisk = ! config('docket.hosted') && auth()->user()?->can('manage-server') && ! app(\App\Services\SchedulerHeartbeat::class)->isHealthy() && filled(config('filesystems.disks.offsite.bucket')))
                @if ($backupsAtRisk || session('status') || session('error'))
                    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 pt-6 space-y-4">
                        @if ($backupsAtRisk)
                            <div class="p-4 rounded-md bg-amber-50 border border-amber-200">
                                <p class="text-sm text-amber-800">
                                    {{ __('Off-site backups are not running: the scheduler cron has not run recently. Saved pages are still fetched, but your backups stopped. Add this cron line on your server:') }}
                                </p>
                                <code class="mt-2 block rounded bg-amber-100 px-3 py-2 text-xs text-amber-900 break-all">{{ app(\App\Services\Installer::class)->cronLine() }}</code>
                                <p class="mt-2 text-xs text-amber-700">
                                    {{ __('The warning disappears within a minute of the cron running. The Settings page also offers a cron URL for hosts without crontab access.') }}
                                </p>
                            </div>
                        @endif
                        @if (session('status'))
                            <x-alert />
                        @endif
                        @if (session('error'))
                            <x-alert type="error" :message="session('error')" />
                        @endif
                    </div>
                @endif

                {{ $slot }}
            </main>
        </div>
    </div>

    @include('partials.quick-add')
    @include('partials.shortcuts')
    <x-scroll-to-top />
</body>

</html>
