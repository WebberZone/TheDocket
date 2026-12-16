<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold leading-tight text-slate-800">{{ __('Lists') }}</h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Lists collect links around a topic or project. A link can be in several lists; tags are lighter labels you can use across your library.') }}</p>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <form method="post" action="{{ route('lists.store') }}" class="flex flex-wrap items-start gap-2">
                @csrf
                <input type="hidden" name="stay" value="1">
                <div class="min-w-0 flex-1">
                    <label for="list-name" class="sr-only">{{ __('List name') }}</label>
                    <input id="list-name" name="name" type="text" maxlength="100" required value="{{ old('name') }}" placeholder="{{ __('New list name, for example WordPress') }}"
                        class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                    <x-input-error class="mt-2" :messages="$errors->get('name')" />
                </div>
                <x-primary-button>{{ __('Create list') }}</x-primary-button>
            </form>

            @if ($lists->isEmpty())
                <div class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-slate-600">{{ __('Your lists will appear here. Create one to start collecting links by topic or project.') }}</div>
            @else
<div x-data="bulkSelection" data-action="delete" data-ids="{{ $lists->pluck('id')->map(fn ($id) => (string) $id)->values()->toJson() }}"
                    data-confirm-delete="{{ __('Delete the selected lists? The saved links will stay in your library.') }}" data-confirm-title="{{ __('Delete selected lists?') }}">
                    <form id="bulk" method="post" action="{{ route('lists.bulk-destroy') }}" @submit="submit($event)" class="mb-3 flex flex-wrap items-center gap-3 text-sm">
                        @csrf
                        <label class="flex items-center gap-2 text-slate-600">
                            <input type="checkbox" class="rounded border-slate-300 text-teal-700 focus:ring-teal-500" :checked="all" @change="toggleAll()">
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
                    @foreach ($lists as $list)
                        <li class="flex items-center gap-4 p-4">
                            <input type="checkbox" name="ids[]" value="{{ $list->id }}" form="bulk" x-model="selected" aria-label="{{ __('Select :name', ['name' => $list->name]) }}"
                                class="rounded border-slate-300 text-teal-700 focus:ring-teal-500">
                            <a href="{{ route('lists.show', $list) }}" class="min-w-0 flex-1 font-semibold text-teal-800 underline underline-offset-2">{{ $list->name }}</a>
                            <span class="text-sm text-slate-500">{{ trans_choice(':count link|:count links', $list->items_count) }}</span>
                            <form method="post" action="{{ route('lists.destroy', $list) }}" data-confirm="{{ __('Delete this list? The saved links will stay in your library.') }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="min-h-8 px-1 text-sm text-red-700 underline underline-offset-2">{{ __('Delete') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                </div>
            @endif
        </div>
    </div>

</x-app-layout>
