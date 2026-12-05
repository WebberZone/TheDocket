@php
    $quickAddLists = \App\Models\ReadingList::query()->orderBy('name')->get();
    $quickAddCurrentList = request()->route('list');
    $quickAddSelectedList = old('list_id', $quickAddCurrentList instanceof \App\Models\ReadingList ? $quickAddCurrentList->id : '');
@endphp
<div x-data="{ open: @json($errors->has('url')) }" @keydown.escape.window="open = false" class="fixed bottom-[max(1.25rem,env(safe-area-inset-bottom))] right-[max(1.25rem,env(safe-area-inset-right))] z-50">
    <div x-cloak x-show="open" x-transition class="absolute bottom-16 right-0 w-[min(22rem,calc(100vw-2rem))] rounded-xl border border-slate-200 bg-white p-4 shadow-xl" role="region" aria-label="{{ __('Quick add a link') }}">
        <form method="post" action="{{ route('items.store') }}" class="space-y-3">
            @csrf
            <input type="hidden" name="return_to" value="{{ request()->getRequestUri() }}">
            <h2 class="text-lg font-semibold text-slate-900">{{ __('Save a link') }}</h2>
            <label for="quick-add-url" class="sr-only">{{ __('Link URL') }}</label>
            <input id="quick-add-url" name="url" type="text" inputmode="url" required value="{{ old('url') }}" placeholder="{{ __('Paste a link') }}" class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
            <x-input-error :messages="$errors->get('url')" />
            @if ($quickAddLists->isNotEmpty())
                <label for="quick-add-list" class="sr-only">{{ __('Add to list') }}</label>
                <select id="quick-add-list" name="list_id" class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                    <option value="">{{ __('No list') }}</option>
                    @foreach ($quickAddLists as $readingList)
                        <option value="{{ $readingList->id }}" @selected((string) $quickAddSelectedList === (string) $readingList->id)>{{ $readingList->name }}</option>
                    @endforeach
                </select>
            @endif
            <div class="flex items-center justify-between gap-3">
                <button type="button" @click="open = false" class="text-sm text-slate-600 underline underline-offset-2">{{ __('Cancel') }}</button>
                <x-primary-button>{{ __('Save link') }}</x-primary-button>
            </div>
        </form>
    </div>
    <button type="button" @click="open = !open" aria-label="{{ __('Add a link') }}" :aria-expanded="open" class="flex h-14 w-14 items-center justify-center rounded-full bg-teal-700 text-white shadow-lg transition hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-2">
        <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
        </svg>
    </button>
</div>
