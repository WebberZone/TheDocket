<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold leading-tight text-slate-800">{{ __('Follow-ups') }}</h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Reading reminders you have set, and saved links whose page has stopped answering.') }}</p>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section aria-labelledby="reminders-title" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="reminders-title" class="text-lg font-medium text-slate-900">{{ __('Reminders') }}</h2>
                <ul class="mt-3 divide-y divide-slate-200 text-sm">
                    @forelse ($reminders as $item)
                        <li class="flex flex-wrap items-center gap-3 py-3">
                            <a href="{{ route('items.show', $item) }}" class="min-w-0 flex-1 font-medium text-teal-800 underline underline-offset-2">{{ $item->displayTitle() }}</a>
                            <span class="{{ $item->remind_on?->lte(today()) ? 'font-semibold text-slate-900' : 'text-slate-500' }}">
                                {{ $item->remind_on?->lte(today()) ? __('Due') : '' }} {{ $item->remind_on?->format('j F Y') }}
                            </span>
                            <form method="post" action="{{ route('items.unremind', $item) }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="text-slate-600 underline underline-offset-2">{{ __('Done') }}</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-3 text-slate-600">{{ __('No reminders. Set one from an article.') }}</li>
                    @endforelse
                </ul>
            </section>

            <section aria-labelledby="broken-title" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="broken-title" class="text-lg font-medium text-slate-900">{{ __('Broken links') }}</h2>
                @unless ($checking)
                    <p class="mt-1 text-sm text-slate-600">{{ __('Link checking is off. Turn it on under Settings, Fetching & images.') }}</p>
                @endunless
                <ul class="mt-3 divide-y divide-slate-200 text-sm">
                    @forelse ($broken as $item)
                        <li class="flex flex-wrap items-center gap-3 py-3">
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('items.show', $item) }}" class="font-medium text-teal-800 underline underline-offset-2">{{ $item->displayTitle() }}</a>
                                <p class="text-slate-500">{{ $item->host() }} · {{ $item->link_error }}</p>
                            </div>
                            <form method="post" action="{{ route('items.check-link', $item) }}">
                                @csrf
                                <button type="submit" class="text-slate-600 underline underline-offset-2">{{ __('Check again') }}</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-3 text-slate-600">{{ __('No broken links found.') }}</li>
                    @endforelse
                </ul>
                <div class="mt-4">{{ $broken->links() }}</div>
            </section>
        </div>
    </div>
</x-app-layout>
