<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Tags" :title="__('Tags')" :description="__('Tags are flexible labels such as WordPress or research. Add several to a link to find it across your library.')" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <form method="post" action="{{ route('tags.store') }}" class="mb-6 flex flex-wrap items-start gap-2">
                @csrf
                <div class="min-w-0 flex-1">
                    <label for="new-tags" class="sr-only">{{ __('Add tags') }}</label>
                    <input id="new-tags" name="names" type="text" required maxlength="1000" value="{{ old('names') }}" placeholder="{{ __('Add tags, separated by commas') }}"
                        class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                    <x-input-error class="mt-2" :messages="$errors->get('names')" />
                </div>
                <x-primary-button>{{ __('Add tag') }}</x-primary-button>
            </form>
            <x-input-error class="mb-4" :messages="$errors->get('name')" />

            @if ($merge = session('merge'))
                <div class="mb-4 rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                    <p>{{ trans_choice('Merge “:from” (:count link) into “:into”? This cannot be undone.|Merge “:from” (:count links) into “:into”? This cannot be undone.', $merge['count'], ['from' => $merge['from'], 'into' => $merge['into']]) }}</p>
                    <form method="post" action="{{ route('tags.update', $merge['id']) }}" class="mt-3 flex items-center gap-4">
                        @csrf
                        @method('patch')
                        <input type="hidden" name="name" value="{{ $merge['into'] }}">
                        <input type="hidden" name="merge" value="1">
                        <input type="hidden" name="q" value="{{ $q }}">
                        <input type="hidden" name="sort" value="{{ $sort }}">
                        <x-danger-button>{{ __('Merge tags') }}</x-danger-button>
                        <a href="{{ route('tags.index', array_filter(['q' => $q])) }}" class="underline underline-offset-2">{{ __('Cancel') }}</a>
                    </form>
                </div>
            @endif

            @if ($q !== '' || $sort !== 'name' || $tags->isNotEmpty())
                <form method="get" action="{{ route('tags.index') }}" class="mb-4 flex flex-wrap items-center gap-2" role="search">
                    <label for="tag-q" class="sr-only">{{ __('Find a tag') }}</label>
                    <input id="tag-q" name="q" type="search" maxlength="100" value="{{ $q }}" placeholder="{{ __('Find a tag') }}"
                        class="w-56 rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                    <label for="tag-sort" class="sr-only">{{ __('Sort') }}</label>
                    <select id="tag-sort" name="sort" data-autosubmit class="rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                        <option value="name" @selected($sort === 'name')>{{ __('A to Z') }}</option>
                        <option value="most" @selected($sort === 'most')>{{ __('Most used') }}</option>
                        <option value="unused" @selected($sort === 'unused')>{{ __('Unused only') }}</option>
                    </select>
                    <x-secondary-button type="submit">{{ __('Find') }}</x-secondary-button>
                </form>
            @endif

            @if ($tags->isEmpty() && $q !== '')
                <p class="text-slate-500">{{ __('No tags match “:q”.', ['q' => $q]) }}</p>
            @elseif ($tags->isEmpty() && $sort === 'unused')
                <p class="text-slate-500">{{ __('Every tag is on at least one link.') }}</p>
            @elseif ($tags->isEmpty())
                <div class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-slate-500">
                    {{ __('No tags yet. Add them when you save a link, in the reader, or with the bulk actions.') }}
                </div>
            @else
<div x-data="bulkSelection" data-action="delete" data-ids="{{ $tags->pluck('id')->map(fn ($id) => (string) $id)->values()->toJson() }}"
                    data-confirm-delete="{{ __('Delete the selected tags? The items stay; only the tags are removed.') }}" data-confirm-title="{{ __('Delete selected tags?') }}">
                    <form id="bulk" method="post" action="{{ route('tags.bulk-destroy') }}" @submit="submit($event)" class="mb-3 flex min-h-9 flex-wrap items-center gap-3 text-sm">
                        @csrf
                        <label class="flex items-center gap-2 text-slate-600">
                            <input type="checkbox" class="rounded border-slate-300 focus:ring-teal-500" :checked="all" @change="toggleAll()">
                            {{ __('Select all') }}
                        </label>
                        <template x-if="count > 0">
                            <div class="flex items-center gap-3">
                                <span class="text-slate-500" x-text="countLabel"></span>
                                <button type="submit" class="rounded-md border border-red-300 px-3 py-1 font-medium text-red-700 hover:bg-red-50">{{ __('Delete selected') }}</button>
                            </div>
                        </template>
                    </form>
                    <x-input-error class="mb-3" :messages="$errors->get('ids')" />

                <ul class="divide-y divide-slate-200 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    @foreach ($tags as $tag)
                        <li class="flex flex-wrap items-center gap-3 px-4 py-3" x-data="{ editing: false }">
                            <input type="checkbox" name="ids[]" value="{{ $tag->id }}" form="bulk" x-model="selected" aria-label="{{ __('Select :name', ['name' => $tag->name]) }}"
                                class="rounded border-slate-300 focus:ring-teal-500">
                            <div class="min-w-0 flex-1" x-show="! editing">
                                <a href="{{ route('items.tagged', $tag) }}" class="font-medium text-slate-900 hover:text-teal-800">{{ $tag->name }}</a>
                                <span class="ml-2 text-sm text-slate-500">{{ trans_choice(':count item|:count items', $tag->items_count) }}</span>
                            </div>

                            <form x-show="editing" x-cloak method="post" action="{{ route('tags.update', $tag) }}" class="flex flex-1 items-center gap-2">
                                @csrf
                                @method('patch')
                                <input type="hidden" name="q" value="{{ $q }}">
                                <input type="hidden" name="sort" value="{{ $sort }}">
                                <label for="tag-{{ $tag->id }}" class="sr-only">{{ __('New name') }}</label>
                                <input id="tag-{{ $tag->id }}" name="name" type="text" value="{{ $tag->name }}" required
                                    class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                                <x-primary-button class="py-1.5">{{ __('Rename') }}</x-primary-button>
                            </form>

                            <div class="flex items-center gap-4 text-sm">
                                <button type="button" @click="editing = ! editing" data-focus="tag-{{ $tag->id }}" class="text-slate-700 hover:text-teal-800">
                                    <span x-show="! editing">{{ __('Rename') }}</span>
                                    <span x-show="editing" x-cloak>{{ __('Cancel') }}</span>
                                </button>
                                <form method="post" action="{{ route('tags.destroy', $tag) }}"
                                    data-confirm="{{ __('Delete this tag? The items stay; only the tag is removed.') }}" data-confirm-label="{{ __('Delete tag') }}">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" class="text-slate-700 hover:text-red-700">{{ __('Delete') }}</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
                </div>
                <p class="mt-3 text-sm text-slate-500">{{ __('Renaming a tag to the name of another one merges them.') }}</p>
            @endif
        </div>
    </div>
</x-app-layout>
