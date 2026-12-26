@php
    $quickAddLists = \App\Models\ReadingList::query()->orderBy('name')->get();
    $quickAddCurrentList = request()->route('list');
    $quickAddSelectedList = old('list_id', $quickAddCurrentList instanceof \App\Models\ReadingList ? $quickAddCurrentList->id : '');
    $quickAddCurrentTag = request()->route('tag');
    $quickAddNotes = app(\App\Services\Features::class)->enabled(\App\Enums\Feature::Notes);
@endphp
<div class="fixed bottom-[max(1.25rem,env(safe-area-inset-bottom))] right-[max(1.25rem,env(safe-area-inset-right))] z-50">
    <dialog id="quick-add-dialog" class="docket-dialog" aria-labelledby="quick-add-title" @if (old('quick_add') && $errors->hasAny(['url', 'tags', 'note'])) data-open-on-load @endif>
        <form method="post" action="{{ route('items.store') }}" class="space-y-3">
            @csrf
            <input type="hidden" name="quick_add" value="1">
            <input type="hidden" name="return_to" value="{{ request()->getRequestUri() }}">
            <h2 id="quick-add-title" class="text-lg font-semibold text-slate-900">{{ __('Save a link') }}</h2>
            <label for="quick-add-url" class="mb-1 block text-sm font-medium text-slate-700">{{ __('Link URL') }}</label>
            <input id="quick-add-url" name="url" type="text" inputmode="url" required value="{{ old('url') }}" placeholder="{{ __('Paste a link') }}" autofocus class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
            <x-input-error :messages="$errors->get('url')" />
            <label for="quick-add-tags" class="mb-1 block text-sm font-medium text-slate-700">{{ __('Tags') }}</label>
            <input id="quick-add-tags" name="tags" type="text" data-tag-input="{{ route('tags.suggest', [], false) }}" value="{{ old('tags', $quickAddCurrentTag instanceof \App\Models\Tag ? $quickAddCurrentTag->name : '') }}" placeholder="{{ __('Separated by commas') }}" class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
            <x-input-error :messages="$errors->get('tags')" />
            @if ($quickAddLists->isNotEmpty())
                <label for="quick-add-list" class="mb-1 block text-sm font-medium text-slate-700">{{ __('Add to list') }}</label>
                <select id="quick-add-list" name="list_id" class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                    <option value="">{{ __('No list') }}</option>
                    @foreach ($quickAddLists as $readingList)
                        <option value="{{ $readingList->id }}" @selected((string) $quickAddSelectedList === (string) $readingList->id)>{{ $readingList->name }}</option>
                    @endforeach
                </select>
            @endif
            @if ($quickAddNotes)
                <label for="quick-add-note" class="mb-1 block text-sm font-medium text-slate-700">{{ __('Note (optional)') }}</label>
                <textarea id="quick-add-note" name="note" rows="3" class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">{{ old('quick_add') ? old('note') : '' }}</textarea>
                <x-input-error :messages="old('quick_add') ? $errors->get('note') : []" />
            @endif
            <div class="flex items-center justify-between gap-3">
                <button type="button" data-dialog-close class="text-sm text-slate-600 underline underline-offset-2">{{ __('Cancel') }}</button>
                <x-primary-button>{{ __('Save link') }}</x-primary-button>
            </div>
        </form>
    </dialog>
    <button type="button" data-dialog-open="quick-add-dialog" aria-label="{{ __('Add a link') }}" aria-haspopup="dialog" aria-controls="quick-add-dialog" class="docket-quick-add flex h-14 w-14 items-center justify-center rounded-full bg-teal-700 text-white shadow-lg transition hover:bg-teal-800 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:ring-offset-2">
        <x-icon name="plus" class="h-7 w-7 stroke-2" />
    </button>
</div>
