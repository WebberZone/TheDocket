<x-app-layout>
    @php
        $size = static fn (int $bytes): string => \Illuminate\Support\Number::fileSize($bytes, maxPrecision: 1);
        $total = array_sum($used['bytes']);
        $parts = [
            'database' => __('Links, article text and search'),
            'images' => __('Pictures'),
            'copies' => __('Page copies'),
            'pdfs' => __('PDFs'),
        ];
    @endphp

    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Storage" :title="__('Storage')" :description="__('See what takes up space, and make room.')" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section aria-labelledby="used-title" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="used-title" class="text-lg font-semibold text-slate-900">
                    {{ $limit === null ? __(':used used', ['used' => $size($total)]) : __(':used of :limit used', ['used' => $size($total), 'limit' => $size($limit)]) }}
                </h2>
                @if ($limit !== null)
                    <progress class="mt-3 h-2 w-full appearance-none rounded bg-slate-200 [&::-webkit-progress-bar]:bg-slate-200 [&::-webkit-progress-value]:bg-teal-700 [&::-moz-progress-bar]:bg-teal-700" aria-labelledby="used-title" max="{{ $limit }}" value="{{ min($total, $limit) }}"></progress>
                @endif
                <dl class="mt-4 divide-y divide-slate-200 text-sm">
                    @foreach ($parts as $key => $label)
                        @continue($used['bytes'][$key] === 0)
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-slate-600">{{ $label }}</dt>
                            <dd class="font-medium text-slate-900">{{ $size($used['bytes'][$key]) }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($used['bytes']['database'] > $total / 2)
                    <p class="mt-3 text-sm text-slate-600">{{ __('Most of this is article text. Delete links, then empty the Trash, to free it.') }}</p>
                @endif
            </section>

            @if ($used['trashed'] > 0 || $used['bytes']['copies'] > 0)
                <section aria-labelledby="room-title" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 id="room-title" class="text-lg font-semibold text-slate-900">{{ __('Make room') }}</h2>
                    <ul class="mt-2 divide-y divide-slate-200 text-sm">
                        @if ($used['trashed'] > 0)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <p class="text-slate-600">{{ trans_choice(':count link in the Trash still takes up space.|:count links in the Trash still take up space.', $used['trashed'], ['count' => number_format($used['trashed'])]) }} <a href="{{ route('trash.index') }}" class="text-teal-800 underline underline-offset-2">{{ __('Open the Trash') }}</a></p>
                                <form method="post" action="{{ route('trash.empty') }}" data-confirm="{{ __('Empty the Trash? Every link in it is deleted for good. This cannot be undone.') }}">
                                    @csrf
                                    @method('delete')
                                    <x-danger-button>{{ __('Empty Trash') }}</x-danger-button>
                                </form>
                            </li>
                        @endif
                        @if ($used['bytes']['copies'] > 0)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <p class="text-slate-600">{{ __('Page copies use :size. Your links and their article text stay when you delete them.', ['size' => $size($used['bytes']['copies'])]) }}</p>
                                <form method="post" action="{{ route('storage.page-copies.destroy') }}" data-confirm="{{ __('Delete every page copy? A page that has gone from the web cannot be copied again.') }}">
                                    @csrf
                                    @method('delete')
                                    <x-danger-button>{{ __('Delete all page copies') }}</x-danger-button>
                                </form>
                            </li>
                        @endif
                    </ul>
                </section>
            @endif

            <section aria-labelledby="largest-title" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="largest-title" class="text-lg font-semibold text-slate-900">{{ __('Largest links') }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __('A deleted link takes up space until the Trash is emptied.') }}</p>
                <ul class="mt-2 divide-y divide-slate-200 text-sm">
                    @forelse ($largest as $item)
                        <li class="flex flex-wrap items-center gap-3 py-3">
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('items.show', $item) }}" class="font-medium text-teal-800 underline underline-offset-2">{{ $item->displayTitle() }}</a>
                                <p class="text-slate-500">{{ $item->site_name ?: $item->host() }} · {{ $size((int) $item->total_bytes) }}</p>
                            </div>
                            @if ($item->image_bytes > 0)
                                <a href="{{ route('items.images', $item) }}" class="text-slate-600 underline underline-offset-2" aria-label="{{ __('Pictures in :title', ['title' => $item->displayTitle()]) }}">{{ __('Pictures (:size)', ['size' => $size((int) $item->image_bytes)]) }}</a>
                            @endif
                            <form method="post" action="{{ route('items.destroy', $item) }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="text-red-700 underline underline-offset-2" aria-label="{{ __('Delete :title', ['title' => $item->displayTitle()]) }}">{{ __('Delete') }}</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-3 text-slate-600">{{ __('No link has pictures or files saved with it.') }}</li>
                    @endforelse
                </ul>
                <div class="mt-4">{{ $largest->links() }}</div>
            </section>
        </div>
    </div>
</x-app-layout>
