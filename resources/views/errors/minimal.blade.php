{{-- Replaces Laravel's own, whose inline styles the content security policy blocks. No session, user or database here. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full {{ \App\Support\Theme::htmlClass() }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — {{ \App\Support\Branding::name() }}</title>
    @vite(['resources/css/app.css'])
    @include('partials.brand-styles')
</head>

<body class="flex min-h-full items-center justify-center bg-slate-100 px-4 font-sans text-slate-900 antialiased">
    <main class="max-w-md text-center">
        <p class="text-sm font-semibold text-slate-600">@yield('code')</p>
        <h1 class="mt-1 text-2xl font-semibold">@yield('message')</h1>
        <p class="mt-6"><a href="{{ url('/') }}" class="text-teal-800 underline underline-offset-2">{{ __('Go to your Inbox') }}</a></p>
    </main>
</body>

</html>
