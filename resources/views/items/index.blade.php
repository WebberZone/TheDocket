<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4">
            @php
                $features = app(\App\Services\Features::class);
                $grid = request()->cookie(\App\Http\Controllers\LayoutController::COOKIE) === 'grid';
                $area = match ($view) {
                    'archive' => \App\Enums\Area::Archive,
                    'favourites' => \App\Enums\Area::Favourites,
                    'search' => \App\Enums\Area::Search,
                    'tag' => \App\Enums\Area::Tags,
                    'list' => \App\Enums\Area::Lists,
                    'saved' => \App\Enums\Area::SavedViews,
                    default => \App\Enums\Area::Inbox,
                };
            @endphp
            <x-page-header :area="$area" :description="$description">
                <x-slot name="title">
                    @if ($view === 'tag')
                        <span class="text-slate-500">{{ __('Tag:') }}</span>
                    @endif
                    {{ $heading }}
                </x-slot>
                @if (($fetch ?? null) !== null)
                    <a href="{{ route('items.index') }}" class="mt-1 inline-block text-sm text-teal-800 underline underline-offset-2">{{ __('Clear filter and show the Inbox') }}</a>
                @endif
                @isset($savedView)
                    <a href="{{ route('saved-views.edit', $savedView) }}" class="mt-1 inline-block text-sm text-teal-800 underline underline-offset-2">{{ __('Edit this view') }}</a>
                @endisset
                @if ($features->enabled(\App\Enums\Feature::Epub) && $items->total() > 0 && (($view === 'list' && isset($list)) || ($view === 'tag' && isset($tag))))
                    @php($group = $view === 'list' ? ['lists', $list] : ['tags', $tag])
                    <div class="mt-2 flex flex-wrap items-center gap-3 text-sm">
                        <a href="{{ route($group[0].'.epub', $group[1]) }}" data-no-progress class="text-teal-800 underline underline-offset-2">{{ __('Download as EPUB') }}</a>
                        @php($kindle = app(\App\Services\Epub\Kindle::class))
                        @if ($kindle->available() && $kindle->address())
                            <form method="post" action="{{ route($group[0].'.kindle', $group[1]) }}">
                                @csrf
                                <button type="submit" class="text-teal-800 underline underline-offset-2">{{ __('Send to Kindle') }}</button>
                            </form>
                        @elseif ($kindle->available())
                            <a href="{{ route('settings.show', \App\Enums\SettingsSection::Kindle) }}" class="text-teal-800 underline underline-offset-2">{{ __('Set up Send to Kindle') }}</a>
                        @endif
                    </div>
                @endif
                @if (($corrected ?? null) !== null)
                    <p class="mt-1 text-sm text-slate-600" role="status">{{ __('Nothing matches “:q”. Showing results for “:corrected”.', ['q' => $q, 'corrected' => $corrected]) }}</p>
                @endif
                <p class="mt-1 text-sm text-slate-500" data-list-count>
                    @if ($q !== '')
                        {{ trans_choice(':count result for “:q”|:count results for “:q”', $items->total(), ['q' => $q]) }}
                    @else
                        {{ trans_choice(':count item|:count items', $items->total()) }}
                    @endif
                </p>
            </x-page-header>

            <div class="flex flex-wrap items-center gap-2">
                <form method="get" action="{{ $view === 'search' ? route('items.search') : url()->current() }}"
                    class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                    <label for="q" class="sr-only">{{ __('Search') }}</label>
                    <input id="q" name="q" type="search" value="{{ $searchInput ?? $q }}"
                        placeholder="{{ $view === 'search' ? __('Search everything') : __('Search this list') }}"
                        class="min-w-0 flex-1 rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500 sm:w-56 sm:flex-none">

                    <label for="sort" class="sr-only">{{ __('Sort') }}</label>
                    <select id="sort" name="sort" data-autosubmit
                        class="rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                        @if ($q !== '')
                            <option value="" @selected($sort === 'relevance')>{{ __('Most relevant') }}</option>
                        @endif
                        @foreach (\App\Models\Item::SORTS as $value => $label)
                            <option value="{{ $value }}" @selected($sort === $value)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                    <x-secondary-button type="submit" class="max-sm:sr-only">{{ __('Go') }}</x-secondary-button>
                </form>
                @if ($features->enabled(\App\Enums\Feature::SavedViews))
                    @include('items.partials.views')
                @endif
                <form method="post" action="{{ route('layout.update') }}">
                    @csrf
                    <x-layout-toggle name="layout" :layout="$grid ? 'grid' : 'list'" :label="__('List display')" />
                </form>
            </div>
        </div>
    </x-slot>

    @if ($features->enabled(\App\Enums\Feature::Sharing) && (($view === 'list' && isset($list)) || ($view === 'tag' && isset($tag))))
        @include('items.partials.sharing', $view === 'tag' ? ['list' => null] : [])
    @endif

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">

            {{-- Save a link --}}
            @unless (in_array($view, ['search', 'favourites'], true))
            <form method="post" action="{{ route('items.store') }}"
                class="hidden rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:block">
                @csrf
                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                    <div class="sm:basis-full xl:flex-1 xl:basis-0">
                        <label for="url" class="sr-only">{{ __('URL') }}</label>
                        <input id="url" name="url" type="text" inputmode="url" required
                            value="{{ old('quick_add') ? '' : old('url') }}" placeholder="{{ __('Paste a link to save') }}"
                            class="block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                    </div>
                    <div class="sm:flex-1 xl:w-56 xl:flex-none">
                        <label for="tags" class="sr-only">{{ __('Tags') }}</label>
                        <input id="tags" name="tags" type="text" data-tag-input="{{ route('tags.suggest', [], false) }}" value="{{ old('quick_add') ? ($view === 'tag' && $tag ? $tag->name : '') : old('tags', $view === 'tag' && $tag ? $tag->name : '') }}"
                            placeholder="{{ __('Tags (comma-separated)') }}"
                            class="block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                    </div>
                    @if ($lists->isNotEmpty())
                        <div class="sm:flex-1 xl:w-56 xl:flex-none">
                            <label for="save-list" class="sr-only">{{ __('Add to list') }}</label>
                            <select id="save-list" name="list_id" class="block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                                <option value="">{{ __('No list') }}</option>
                                @foreach ($lists as $readingList)
                                    <option value="{{ $readingList->id }}" @selected($list?->id === $readingList->id)>{{ $readingList->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <x-primary-button class="justify-center">{{ __('Save') }}</x-primary-button>
                </div>
                <x-input-error class="mt-2" :messages="old('quick_add') ? [] : $errors->get('url')" />
                @if ($features->enabled(\App\Enums\Feature::Notes))
                    {{-- A failed quick add keeps its note and error in its own dialog. --}}
                    <details class="mt-3" @if (! old('quick_add') && (old('note') || $errors->has('note'))) open @endif>
                        <summary class="cursor-pointer text-sm text-slate-600">{{ __('Add a note') }}</summary>
                        <label for="save-note" class="sr-only">{{ __('Note') }}</label>
                        <textarea id="save-note" name="note" rows="3" placeholder="{{ __('Note (optional)') }}"
                            class="mt-2 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">{{ old('quick_add') ? '' : old('note') }}</textarea>
                        <x-input-error class="mt-2" :messages="old('quick_add') ? [] : $errors->get('note')" />
                    </details>
                @endif
            </form>
            @endunless

            {{-- What a row has to be to stay here, so the script knows which leave. --}}
            @php($viewState = ($fetch ?? null) !== null ? null : ['unread' => 'inbox', 'archive' => 'archive', 'favourites' => 'favourites', 'saved' => isset($savedView) ? ($savedView->filters['state'] ?? 'inbox') : null][$view] ?? null)
            <div class="space-y-6" data-list data-view-state="{{ $viewState }}">
            @if ($items->isEmpty())
                <div data-list-empty class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-slate-500">
                    @if ($q !== '')
                        {{ __('Nothing matches that search.') }}
                    @elseif ($view === 'unread')
                        {{ __('Nothing to read. Save a link, use the bookmarklet, or share to :app from your phone.') }}
                    @elseif ($view === 'archive')
                        {{ __('Nothing archived yet.') }}
                    @elseif ($view === 'favourites')
                        {{ __('No favorites yet.') }}
                    @elseif ($view === 'list')
                        {{ __('No links in this list yet. Save one here, or add one from its page under Edit title, tags and lists.') }}
                    @else
                        {{ __('Nothing here.') }}
                    @endif
                </div>
            @else
                <div x-data="bulkSelection"
                    data-ids="{{ $items->pluck('id')->map(fn ($id) => (string) $id)->values()->toJson() }}"
                    data-confirm-delete="" data-action="{{ old('action') }}"
                    data-all-ids="{{ json_encode($allIds ?? []) }}"
                    data-selected="{{ json_encode(array_map('strval', (array) old('ids', []))) }}">

                    {{-- Bulk actions: the checkboxes below join this form via form="bulk". --}}
                    <form id="bulk" method="post" action="{{ route('items.bulk') }}" @submit="submit($event)"
                        class="mb-3 flex min-h-16 flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm shadow-sm">
                        @csrf
                        <label class="flex cursor-pointer items-center gap-2 font-medium text-slate-700">
                            <input type="checkbox" class="rounded border-slate-300 focus:ring-teal-500"
                                :checked="all" @change="toggleAll()">
                            {{ __('Select all on this page') }}
                        </label>

                        @if ($items->hasPages())
                            @php($matching = min($items->total(), \App\Models\Item::MAX_BULK))
                            <button type="button" x-show="canSelectMore" x-cloak @click="selectMore()" class="cursor-pointer text-teal-800 underline underline-offset-2">
                                {{ $items->total() > $matching ? __('Select the first :count matching', ['count' => $matching]) : __('Select all :count matching', ['count' => $matching]) }}
                            </button>
                            <input type="hidden" name="more" :value="more">
                        @endif

                        <template x-if="count > 0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-slate-500" x-text="countLabel"></span>
                                <label for="bulk-action" class="sr-only">{{ __('Action') }}</label>
                                <select id="bulk-action" name="action" x-model="action" required
                                    class="rounded-md border-slate-300 py-1 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                                    <option value="">{{ __('Choose an action…') }}</option>
                                    @foreach (\App\Http\Controllers\BulkItemController::ACTIONS as $value => $label)
                                        @continue($value === 'list' && $lists->isEmpty())
                                        <option value="{{ $value }}">{{ __($label) }}</option>
                                    @endforeach
                                </select>
                                <label for="bulk-tags" x-show="tagging" x-cloak class="sr-only">{{ __('Tags to add') }}</label>
                                <span x-show="tagging" x-cloak>
                                    <input id="bulk-tags" name="tags" type="text" data-tag-input="{{ route('tags.suggest', [], false) }}" placeholder="{{ __('Tags to add') }}"
                                        class="w-64 max-w-full rounded-md border-slate-300 py-1 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                                </span>
                                @if ($lists->isNotEmpty())
                                    <span x-show="listing" x-cloak>
                                        <label for="bulk-list" class="sr-only">{{ __('List') }}</label>
                                        <select id="bulk-list" name="list_id" class="rounded-md border-slate-300 py-1 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                                            <option value="">{{ __('Choose a list…') }}</option>
                                            @foreach ($lists as $readingList)
                                                <option value="{{ $readingList->id }}">{{ $readingList->name }}</option>
                                            @endforeach
                                        </select>
                                    </span>
                                @endif
                                <x-secondary-button type="submit" class="py-1">{{ __('Apply') }}</x-secondary-button>
                            </div>
                        </template>
                    </form>
                    <x-input-error class="mb-3" :messages="array_merge($errors->get('ids'), $errors->get('action'), $errors->get('tags'), $errors->get('list_id'))" />

                    @php($remindersOn = $features->enabled(\App\Enums\Feature::Reminders))
                    @php($notesOn = $features->enabled(\App\Enums\Feature::Notes))
                    <ul data-rows class="{{ $grid ? 'grid gap-4 sm:grid-cols-2 xl:grid-cols-4' : 'divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white shadow-sm' }}">
                        @foreach ($items as $item)
                            @include('items.partials.row', ['item' => $item])
                        @endforeach
                    </ul>
                </div>

                <div data-pages>
                    {{ $items->links() }}
                </div>
            @endif
            </div>

            @include('items.partials.notices')
        </div>
    </div>
</x-app-layout>
