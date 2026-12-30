{{-- The bell and its choices. The presets and the date are separate forms, so
     the date field cannot block or override a preset. --}}
@props(['item', 'align' => 'left-0', 'panel' => 'border-slate-200 bg-white text-slate-800'])
<details data-popover {{ $attributes->class('relative') }}>
    <summary title="{{ __('Remind me') }}"
        @class(['flex min-h-8 min-w-8 cursor-pointer list-none items-center justify-center rounded-md focus-visible:outline-2 focus-visible:outline-teal-600 [&::-webkit-details-marker]:hidden',
            'text-orange-600' => $item->remind_on !== null])>
        <x-icon name="bell" class="h-5 w-5" />
        <span class="sr-only">{{ __('Remind me') }}</span>
    </summary>
    <div class="absolute {{ $align }} z-20 mt-1 w-56 space-y-3 rounded-lg border p-3 text-sm shadow-lg {{ $panel }}">
        <form method="post" action="{{ route('items.remind', $item) }}" class="m-0 flex flex-col items-start">
            @csrf
            @method('put')
            <p class="mb-1 font-semibold">{{ __('Remind me') }}</p>
            @foreach (['tomorrow' => __('Tomorrow'), 'weekend' => __('This weekend'), 'next-week' => __('Next week')] as $when => $label)
                <button type="submit" name="when" value="{{ $when }}" class="w-full cursor-pointer py-1 text-left hover:underline">{{ $label }}</button>
            @endforeach
        </form>
        <form method="post" action="{{ route('items.remind', $item) }}" class="m-0">
            @csrf
            @method('put')
            <label for="remind-{{ $item->id }}" class="mb-1 block">{{ __('Pick a date') }}</label>
            <span class="flex items-center gap-2">
                <input id="remind-{{ $item->id }}" name="remind_on" type="date" required min="{{ \App\Support\DisplayDate::today()->toDateString() }}" value="{{ $item->remind_on?->toDateString() }}" class="w-full min-w-0 rounded-md border-slate-300 py-1 text-sm text-slate-900">
                <button type="submit" class="cursor-pointer font-medium underline underline-offset-2">{{ __('Set') }}</button>
            </span>
        </form>
        @if ($item->remind_on !== null)
            <form method="post" action="{{ route('items.unremind', $item) }}" class="m-0">
                @csrf
                @method('delete')
                <button type="submit" class="cursor-pointer underline underline-offset-2">{{ __('Clear reminder') }}</button>
            </form>
        @endif
    </div>
</details>
