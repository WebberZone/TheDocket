<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::SavedViews" :title="__('Views')" :description="__('A view is a search you use often, saved with a name.')" />
    </x-slot>

    @php($formAction = $editing ? route('saved-views.update', $editing) : route('saved-views.store'))
    @php($selectedTags = session()->hasOldInput() ? (array) old('tag_ids', []) : ($filters['tag_ids'] ?? []))
    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @unless ($editing)
            <section aria-labelledby="saved-view-list-heading">
                <h2 id="saved-view-list-heading" class="mb-3 text-lg font-semibold text-slate-900">{{ __('Your views') }}</h2>
                @if ($views->isEmpty())
                    <p class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-10 text-center text-slate-600">{{ __('No views yet.') }}</p>
                @else
                    <ul class="divide-y divide-slate-200 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                        @foreach ($views as $savedView)
                            <li class="flex flex-wrap items-center gap-3 p-4">
                                <a href="{{ route('saved-views.show', $savedView) }}" class="min-w-0 flex-1 font-semibold text-teal-800 underline underline-offset-2">{{ $savedView->name }}</a>
                                <a href="{{ route('saved-views.edit', $savedView) }}" class="text-sm text-slate-700 underline underline-offset-2">{{ __('Edit') }}</a>
                                <form method="post" action="{{ route('saved-views.destroy', $savedView) }}" data-confirm="{{ __('Delete this view? Links will not be changed.') }}" data-confirm-label="{{ __('Delete view') }}">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" class="text-sm text-red-700 underline underline-offset-2">{{ __('Delete') }}</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            @endunless

            <form method="post" action="{{ $formAction }}" class="space-y-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                @csrf
                @if ($editing)
                    @method('patch')
                @endif
                <h2 class="text-lg font-semibold text-slate-900">{{ $editing ? __('Edit view') : __('Save a view') }}</h2>
                <div>
                    <label for="view-name" class="block text-sm font-medium text-slate-700">{{ __('Name') }}</label>
                    <input id="view-name" name="name" maxlength="100" required value="{{ old('name', $editing?->name) }}" placeholder="{{ __('Unread under 10 minutes') }}" class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                    <x-input-error class="mt-1" :messages="$errors->get('name')" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label for="view-search" class="block text-sm font-medium text-slate-700">{{ __('Search terms') }}</label>
                        <input id="view-search" maxlength="200" name="q" type="search" value="{{ old('q', $filters['q'] ?? '') }}" placeholder="{{ __('For example, gardening') }}" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm">
                    </div>
                    <div>
                        <label for="view-state" class="block text-sm font-medium text-slate-700">{{ __('Reading state') }}</label>
                        <select id="view-state" name="state" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm">
                            @foreach (['inbox' => 'Inbox', 'archive' => 'Archive', 'favourites' => 'Favorites', 'all' => 'Any state'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('state', $filters['state'] ?? 'inbox') === $value)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="view-list" class="block text-sm font-medium text-slate-700">{{ __('List') }}</label>
                        <select id="view-list" name="list_id" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm">
                            <option value="">{{ __('Any list') }}</option>
                            @foreach ($lists as $list)
                                <option value="{{ $list->id }}" @selected((string) old('list_id', $filters['list_id'] ?? '') === (string) $list->id)>{{ $list->name }}</option>
                            @endforeach
                        </select>
                        @if (($filters['list_id'] ?? null) && ! $lists->contains('id', $filters['list_id']))
                            <p class="mt-1 text-sm text-amber-800">{{ __('The selected list was deleted. Saving removes it from this view.') }}</p>
                        @endif
                        <x-input-error :messages="$errors->get('list_id')" />
                    </div>
                    <div>
                        <label for="view-reading-time" class="block text-sm font-medium text-slate-700">{{ __('Maximum reading time') }}</label>
                        <div class="mt-1 flex items-center gap-2">
                            <input id="view-reading-time" name="max_reading_time" type="number" min="1" max="1440" value="{{ old('max_reading_time', $filters['max_reading_time'] ?? '') }}" class="block w-full rounded-md border-slate-300 text-sm shadow-sm">
                            <span class="text-sm text-slate-500">{{ __('minutes') }}</span>
                        </div>
                    </div>
                    <div>
                        <label for="view-source" class="block text-sm font-medium text-slate-700">{{ __('Source') }}</label>
                        <select id="view-source" name="source" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm">
                            <option value="">{{ __('Any source') }}</option>
                            @foreach ($sources as $source)
                                <option value="{{ $source->value }}" @selected(old('source', $filters['source'] ?? '') === $source->value)>{{ $source->value === 'api' ? 'API' : __(ucfirst($source->value)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="view-sort" class="block text-sm font-medium text-slate-700">{{ __('Sort order') }}</label>
                        <select id="view-sort" name="sort" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm">
                            @foreach ($sorts as $value => $label)
                                <option value="{{ $value }}" @selected(old('sort', $sort) === $value)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <fieldset>
                    <legend class="text-sm font-medium text-slate-700">{{ __('Tags') }}</legend>
                    @if (array_diff($filters['tag_ids'] ?? [], $tags->modelKeys()))
                        <p class="text-sm text-amber-800">{{ __('Some selected tags were deleted. Saving removes them from this filter.') }}</p>
                    @endif
                    @if ($tags->isEmpty())
                        <p class="mt-1 text-sm text-slate-500">{{ __('Add tags to links to filter by tag.') }}</p>
                    @else
                        <div class="mt-2 flex max-h-48 flex-wrap gap-x-5 gap-y-2 overflow-y-auto rounded-md border border-slate-200 p-3">
                            @foreach ($tags as $tag)
                                <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="tag_ids[]" value="{{ $tag->id }}" @checked(in_array($tag->id, $selectedTags)) class="rounded border-slate-300 focus:ring-teal-500">
                                    {{ $tag->name }}
                                </label>
                            @endforeach
                        </div>
                    @endif
                </fieldset>
                <x-input-error :messages="$errors->get('q')" />
                <x-input-error :messages="$errors->get('sort')" />
                <x-input-error :messages="$errors->get('tag_ids')" />
                <x-input-error :messages="$errors->get('state')" />
                <x-input-error :messages="$errors->get('max_reading_time')" />
                @foreach ($errors->get('tag_ids.*') as $messages)
                    <x-input-error :messages="$messages" />
                @endforeach
                <x-input-error :messages="$errors->get('source')" />
                <div class="flex gap-3">
                    <x-primary-button>{{ $editing ? __('Save changes') : __('Save view') }}</x-primary-button>
                    @if ($editing)
                        <a href="{{ route('saved-views.index') }}" class="rounded-md border border-slate-300 px-4 py-2 text-sm">{{ __('Cancel') }}</a>
                    @endif
                </div>
            </form>

        </div>
    </div>
</x-app-layout>
