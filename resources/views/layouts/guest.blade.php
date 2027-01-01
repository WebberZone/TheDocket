<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ \App\Support\Theme::htmlClass() }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ \App\Support\Branding::name() }}</title>

    @include('partials.pwa')

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.brand-styles')
</head>

<body class="font-sans text-slate-900 antialiased">
    <main class="flex min-h-screen flex-col items-center bg-slate-100 pt-6 sm:justify-center sm:pt-0">
        <a href="/" class="flex flex-col items-center gap-3">
            @if ($wordmark = \App\Support\Branding::wordmark('login'))
                <img src="{{ $wordmark }}" alt="{{ \App\Support\Branding::name() }}" class="brand-plate h-14 max-w-xs rounded-lg object-contain">
            @else
                <x-application-logo place="login" class="h-14 w-14" />
                <span class="text-2xl font-bold tracking-tight text-slate-900">{{ \App\Support\Branding::name() }}</span>
            @endif
        </a>

        <div class="mt-8 w-full bg-white px-8 py-8 shadow-sm border border-slate-200 sm:max-w-md sm:rounded-2xl">
            @if (session('status'))
                <x-alert />
            @endif

            {{ $slot }}
        </div>

        <p class="mt-6 text-xs text-slate-600">{{ implode(' — ', array_filter([\App\Support\Branding::name(), \App\Support\Branding::tagline()])) }}</p>
        <p class="mt-2 text-xs text-slate-500">&copy; {{ date('Y') }} {{ \App\Support\Branding::name() }}</p>
    </main>
</body>

</html>
