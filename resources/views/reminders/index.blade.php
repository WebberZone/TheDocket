<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Reminders" :title="__('Reminders')" :description="__('Links to come back to.')" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section aria-labelledby="reminders-title" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="reminders-title" class="sr-only">{{ __('Reminders') }}</h2>
                <ul class="divide-y divide-slate-200 text-sm">
                    @forelse ($reminders as $item)
                        <li class="flex flex-wrap items-center gap-3 py-3">
                            @include('items.partials.thumbnail')
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('items.show', $item) }}" class="font-medium text-teal-800 underline underline-offset-2">{{ $item->displayTitle() }}</a>
                                <p class="text-slate-500">{{ $item->site_name ?: $item->host() }}</p>
                                <p class="{{ $item->remind_on?->lte(today()) ? 'font-semibold text-slate-900' : 'text-slate-500' }}">
                                    {{ $item->remind_on?->lte(today()) ? __('Due') : __('Due on') }} {{ \App\Support\DisplayDate::long($item->remind_on) }}
                                </p>
                            </div>
                            <form method="post" action="{{ route('items.unremind', $item) }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="text-slate-600 underline underline-offset-2">{{ __('Done') }}</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-3 text-slate-600">{{ __('No reminders. Use the bell on any link to set one.') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-app-layout>
