<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Docket') }}</title>

    @include('partials.pwa')

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="font-sans text-slate-900 antialiased">
    <main class="flex min-h-screen flex-col items-center bg-slate-100 pt-6 sm:justify-center sm:pt-0">
        <a href="/" class="flex flex-col items-center gap-3">
            <x-application-logo class="h-14 w-14" />
            <span class="text-2xl font-bold tracking-tight text-slate-900">{{ config('app.name', 'Docket') }}</span>
        </a>

        <div class="mt-8 w-full bg-white px-8 py-8 shadow-sm border border-slate-200 sm:max-w-md sm:rounded-2xl">
            @if (session('status'))
                <x-alert />
            @endif

            {{ $slot }}
        </div>

        <p class="mt-6 text-xs text-slate-600">{{ config('app.name', 'Docket') }} — save now, read later</p>
    </main>
</body>

</html>
