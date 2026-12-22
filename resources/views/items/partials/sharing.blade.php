<div class="mx-auto max-w-7xl px-4 pt-6 sm:px-6 lg:px-8">
    <section aria-label="{{ __('Sharing') }}" class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 text-sm">
        @isset($list)
        @if ($list->share_token === null)
            <form method="post" action="{{ route('lists.share', $list) }}" class="flex flex-wrap items-center gap-3">
                @csrf
                <button type="submit" class="font-medium text-teal-800 underline underline-offset-2">{{ __('Create a public link') }}</button>
                <span class="text-slate-600">{{ __('Anyone with the link sees the titles and original links, never your saved copies.') }}</span>
            </form>
        @else
            <div class="flex flex-wrap items-center gap-3">
                <span class="font-medium">{{ __('Public link:') }}</span>
                <a href="{{ route('public.list', $list->share_token) }}" class="break-all text-teal-800 underline underline-offset-2">{{ route('public.list', $list->share_token) }}</a>
                <form method="post" action="{{ route('lists.unshare', $list) }}" data-confirm="{{ __('Turn off the public link? Anyone using it will lose access.') }}">
                    @csrf
                    @method('delete')
                    <button type="submit" class="text-red-700 underline underline-offset-2">{{ __('Turn off') }}</button>
                </form>
            </div>
        @endif
        @include('items.partials.feed-link', ['source' => $list, 'routes' => 'lists'])
        @else
            @include('items.partials.feed-link', ['source' => $tag, 'routes' => 'tags'])
        @endisset
    </section>
</div>
