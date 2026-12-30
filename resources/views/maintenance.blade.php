{{-- Written to disk by `down --render` before an update swaps the files, then served without starting Docket: no session, sign-in or database here. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="theme-system">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Names an address: reloading after a form was sent would ask for a page that does not exist. --}}
    <meta http-equiv="refresh" content="10;url=/">
    <title>{{ __('Updating :app') }}</title>
    @vite('resources/css/app.css')
    @include('partials.brand-styles')
</head>

<body class="font-sans text-slate-900 antialiased">
    <main class="flex min-h-screen flex-col items-center justify-center bg-slate-100 p-6">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
            <x-application-logo place="login" class="mx-auto h-14 w-14" />
            <h1 class="mt-4 text-xl font-semibold">{{ __(':app is being updated') }}</h1>
            <p class="mt-2 text-sm text-slate-600">{{ __('It is unavailable for a short while and comes back by itself. This page tries again every few seconds.') }}</p>
            <p class="mt-4 text-sm"><a href="/" class="font-semibold text-teal-800 underline underline-offset-2">{{ __('Try again now') }}</a></p>
        </div>
    </main>
</body>

</html>
