@props(['id', 'hour'])
{{-- The one hour the daily email goes out, offered wherever it can be turned on. --}}
<label class="block text-sm">{{ __('Send it at') }}
    <select name="hour" id="{{ $id }}" class="mt-1 block rounded-md border-slate-300 text-sm">
        @foreach (range(0, 23) as $value)
            <option value="{{ $value }}" @selected($hour === $value)>{{ sprintf('%02d:00', $value) }}</option>
        @endforeach
    </select>
    <span class="mt-1 block text-xs text-slate-500">{{ __('Time in :zone. One email covers reminders and the daily digest.', ['zone' => \App\Support\DisplayDate::zone()]) }}</span>
</label>
