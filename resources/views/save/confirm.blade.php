<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ \App\Support\Theme::htmlClass() }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Save to :app') }}</title>
    @vite(['resources/css/app.css'])
    @include('partials.brand-styles')
</head>

<body class="flex min-h-screen items-center justify-center bg-slate-100 p-6 font-sans text-slate-900 antialiased">
    <main class="w-full max-w-sm rounded-xl border border-slate-200 bg-white p-6 text-center shadow-sm">
        <x-application-logo class="mx-auto h-10 w-10" />
        <h1 class="mt-4 text-lg font-semibold">{{ __('Save this link to :app?') }}</h1>
        <p class="mt-2 break-all text-sm text-slate-600">{{ $title ?: $url }}</p>
        <p class="mt-1 text-xs text-slate-500">{{ $source }}</p>
        <form method="POST" action="{{ $action }}" class="mt-5 flex flex-wrap justify-center gap-3">
            @csrf
            <input type="hidden" name="url" value="{{ $url }}">
            <input type="hidden" name="title" value="{{ $title }}">
            @if (app(\App\Services\Features::class)->enabled(\App\Enums\Feature::Notes))
                <div class="w-full text-left">
                    <label for="save-note" class="sr-only">{{ __('Note') }}</label>
                    <textarea id="save-note" name="note" rows="3" placeholder="{{ __('Note (optional)') }}"
                        class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">{{ old('note') }}</textarea>
                    <x-input-error class="mt-2" :messages="$errors->get('note')" />
                </div>
            @endif
            <a href="{{ route('items.index') }}" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700">{{ __('Cancel') }}</a>
            <button type="submit" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800">{{ __('Save link') }}</button>
        </form>
    </main>
</body>

</html>
