{{-- $source is a list or tag, $routes its route prefix. --}}
@if ($source->feed_token === null)
    <form method="post" action="{{ route($routes.'.feed', $source) }}" class="flex flex-wrap items-center gap-3">
        @csrf
        <button type="submit" class="font-medium text-teal-800 underline underline-offset-2">{{ __('Create a feed address') }}</button>
        <span class="text-slate-600">{{ __('An RSS feed of titles and original links for other apps.') }}</span>
    </form>
@else
    <div class="flex flex-wrap items-center gap-3">
        <span class="font-medium">{{ __('Feed:') }}</span>
        <span class="break-all">{{ route('public.feed', $source->feed_token) }}</span>
        <form method="post" action="{{ route($routes.'.unfeed', $source) }}" data-confirm="{{ __('Turn off this feed? Apps using it will stop receiving it.') }}">
            @csrf
            @method('delete')
            <button type="submit" class="text-red-700 underline underline-offset-2">{{ __('Turn off') }}</button>
        </form>
    </div>
@endif
