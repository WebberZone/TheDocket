<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <x-page-header :area="\App\Enums\Area::Trash" :title="__('Trash')"
                :description="__('Deleted links stay here for :days days, then are removed for good with their stored images.', ['days' => \App\Services\Trash::RETENTION_DAYS])">
                <p class="mt-1 text-sm text-slate-500">{{ trans_choice(':count item|:count items', $items->total()) }}</p>
            </x-page-header>
            @if ($items->total() > 0)
                <form method="post" action="{{ route('trash.empty') }}" data-confirm="{{ __('Empty the Trash? Every link in it is deleted for good. This cannot be undone.') }}">
                    @csrf
                    @method('delete')
                    <x-danger-button>{{ __('Empty Trash') }}</x-danger-button>
                </form>
            @endif
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($items->total() > 0 || $q !== '')
                <form method="get" action="{{ route('trash.index') }}" class="flex flex-wrap items-center gap-2" role="search">
                    <label for="trash-q" class="sr-only">{{ __('Search the Trash') }}</label>
                    <input id="trash-q" name="q" type="search" maxlength="200" value="{{ $q }}" placeholder="{{ __('Search the Trash') }}" class="w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500 sm:w-64">
                    <x-secondary-button type="submit">{{ __('Find') }}</x-secondary-button>
                </form>
            @endif

            @if ($items->isEmpty() && $q !== '')
                <p class="text-slate-500">{{ __('Nothing in the Trash matches that.') }}</p>
            @elseif ($items->isEmpty())
                <div class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-slate-500">
                    {{ __('The Trash is empty.') }}
                </div>
            @else
                <div x-data="bulkSelection" data-ids="{{ $items->pluck('id')->map(fn ($id) => (string) $id)->values()->toJson() }}" data-confirm-delete="">
                <form id="bulk" method="post" action="{{ route('trash.restore') }}" class="mb-3 flex min-h-9 flex-wrap items-center gap-3 text-sm">
                    @csrf
                    <label class="flex items-center gap-2 text-slate-600">
                        <input type="checkbox" class="rounded border-slate-300 focus:ring-teal-500" :checked="all" @change="toggleAll()">
                        {{ __('Select all on this page') }}
                    </label>
                    <template x-if="count > 0">
                        <div class="flex items-center gap-3">
                            <span class="text-slate-500" x-text="countLabel"></span>
                            <x-secondary-button type="submit" class="py-1">{{ __('Restore selected') }}</x-secondary-button>
                            <button type="submit" formaction="{{ route('trash.bulk-destroy') }}" class="rounded-md border border-red-300 px-3 py-1 font-medium text-red-700 hover:bg-red-50"
                                data-confirm="{{ __('Delete the selected links for good? This cannot be undone.') }}">{{ __('Delete for good') }}</button>
                        </div>
                    </template>
                </form>
                <ul class="divide-y divide-slate-200 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    @foreach ($items as $item)
                        <li class="flex gap-3 px-4 py-4 sm:px-5">
                            <input type="checkbox" name="ids[]" value="{{ $item->id }}" form="bulk" x-model="selected" aria-label="{{ __('Select :title', ['title' => $item->displayTitle()]) }}" class="mt-1 rounded border-slate-300 focus:ring-teal-500">
                            <div class="min-w-0">
                            <p class="font-semibold text-slate-900">{{ $item->displayTitle() }}</p>
                            @unless ($item->hasNoPage())
                                <p class="break-all text-xs text-slate-500">{{ $item->originalUrl() }}</p>
                            @endunless
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $item->sourceName() }}
                                <span aria-hidden="true">·</span>
                                {{ __('Deleted :when', ['when' => $item->deleted_at?->diffForHumans()]) }}
                            </p>
                            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                <form method="post" action="{{ route('trash.restore') }}">
                                    @csrf
                                    <input type="hidden" name="ids[]" value="{{ $item->id }}">
                                    <button type="submit" class="min-h-8 px-1 text-slate-600 hover:text-teal-800">{{ __('Restore') }}</button>
                                </form>
                                <form method="post" action="{{ route('trash.destroy', $item->id) }}" data-confirm="{{ __('Delete this item for good? This cannot be undone.') }}">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" class="min-h-8 px-1 text-slate-600 hover:text-red-700">{{ __('Delete for good') }}</button>
                                </form>
                            </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
                </div>
                <div>{{ $items->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
