<!DOCTYPE html>
<html lang="en" class="{{ \App\Support\Theme::htmlClass() }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $list->name }}</title>
    @vite(['resources/css/app.css'])
    @include('partials.brand-styles')
</head>

<body class="bg-slate-50 font-sans text-slate-800 antialiased">
    <main class="mx-auto max-w-3xl px-4 py-10">
        <h1 class="text-2xl font-semibold">{{ $list->name }}</h1>
        @if ($items->isEmpty())
            <p class="mt-6 text-slate-600">{{ __('There are no links here yet.') }}</p>
        @else
            <ul class="mt-6 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                @foreach ($items as $item)
                    @if (preg_match('~^https?://~i', (string) $item->originalUrl()) === 1)
                        <li class="p-4">
                            <a href="{{ $item->originalUrl() }}" rel="noopener noreferrer nofollow" class="break-words font-medium text-teal-800 underline underline-offset-2">{{ $item->displayTitle() }}</a>
                            <span class="mt-1 block text-sm text-slate-500">{{ $item->host() }}</span>
                        </li>
                    @endif
                @endforeach
            </ul>
            <div class="mt-6">{{ $items->links() }}</div>
        @endif
        @php(app(\App\Services\Hooks::class)->action('docket.public.footer', $list))
    </main>
</body>

</html>
