{{-- No session, user or database here: guests and unknown addresses reach it too. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full {{ \App\Support\Theme::htmlClass() }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Page not found') }} — {{ \App\Support\Branding::name() }}</title>
    @vite(['resources/css/app.css'])
</head>

<body class="flex min-h-full items-center justify-center bg-slate-100 px-4 font-sans text-slate-900 antialiased">
    <main class="max-w-md text-center">
        <h1 class="text-2xl font-semibold">{{ __('Page not found') }}</h1>
        <p class="mt-2 text-slate-600">{{ __('This address is wrong, or what was here has been removed.') }}</p>
        <p class="mt-6 flex justify-center gap-6">
            <a href="{{ url('/') }}" class="text-teal-800 underline underline-offset-2">{{ __('Go to your Inbox') }}</a>
            <a href="{{ url('/search') }}" class="text-teal-800 underline underline-offset-2">{{ __('Search') }}</a>
        </p>
    </main>
</body>

</html>
