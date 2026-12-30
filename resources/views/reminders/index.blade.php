<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Reminders" :title="__('Reminders')" :description="__('Links to come back to.')" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($emailAllowed)
                <section aria-labelledby="reminder-email-title" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 id="reminder-email-title" class="sr-only">{{ __('Reminder emails') }}</h2>
                    <form method="post" action="{{ route('reminders.email') }}" class="flex flex-wrap items-start gap-x-6 gap-y-3 text-sm">
                        @csrf
                        @method('put')
                        <label class="flex items-center gap-2 py-2">
                            <x-toggle name="reminders" id="reminder-email" fallback="0" :checked="$email['reminders']" />
                            {{ __('Email me when reminders are due') }}
                        </label>
                        <x-email-hour id="reminder-hour" :hour="$email['hour']" />
                        <x-primary-button class="mt-6">{{ __('Save') }}</x-primary-button>
                    </form>
                    @if (config('mail.default') === 'log')
                        <p class="mt-3 text-sm text-slate-600">{{ __('Outgoing email is not set up, so no email is sent until it is.') }}</p>
                    @endif
                </section>
            @endif

            <section aria-labelledby="reminders-title" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="reminders-title" class="sr-only">{{ __('Reminders') }}</h2>
                <ul class="divide-y divide-slate-200 text-sm">
                    @forelse ($reminders as $item)
                        <li class="flex flex-wrap items-center gap-3 py-3">
                            @include('items.partials.thumbnail')
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('items.show', $item) }}" class="font-medium text-teal-800 underline underline-offset-2">{{ $item->displayTitle() }}</a>
                                <p class="text-slate-500">{{ $item->sourceName() }}</p>
                                <p class="{{ $item->remind_on?->lte(\App\Support\DisplayDate::today()) ? 'font-semibold text-slate-900' : 'text-slate-500' }}">
                                    {{ $item->remind_on?->lte(\App\Support\DisplayDate::today()) ? __('Due') : __('Due on') }} {{ \App\Support\DisplayDate::day($item->remind_on) }}
                                </p>
                            </div>
                            <x-remind-menu :item="$item" align="right-0" class="text-slate-600" />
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
