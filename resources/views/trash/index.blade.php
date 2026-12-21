<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h1 class="text-xl font-semibold leading-tight text-slate-800">{{ __('Trash') }}</h1>
                <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Deleted links stay here for :days days, then are removed for good with their stored images.', ['days' => \App\Services\Trash::RETENTION_DAYS]) }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ trans_choice(':count item|:count items', $items->total()) }}</p>
            </div>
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
            @if ($items->isEmpty())
                <div class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-slate-500">
                    {{ __('The Trash is empty.') }}
                </div>
            @else
                <ul class="divide-y divide-slate-200 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    @foreach ($items as $item)
                        <li class="px-4 py-4 sm:px-5">
                            <p class="font-semibold text-slate-900">{{ $item->displayTitle() }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $item->site_name ?: $item->host() }}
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
                        </li>
                    @endforeach
                </ul>
                <div>{{ $items->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
