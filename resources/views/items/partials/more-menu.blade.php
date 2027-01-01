{{-- The reader's less used actions. --}}
@php
    $copies = ! $pending && ! $item->hasNoPage() && $features->enabled(\App\Enums\Feature::PageCopies);
    $screenshotsOn = $features->enabled(\App\Enums\Feature::Screenshots);
    $screenshots = $screenshotsOn && ! $item->hasNoPage();
    $books = $item->hasArticle() && $features->enabled(\App\Enums\Feature::Epub);
    $manage = ! $pending || $screenshotsOn;
    $row = 'block w-full cursor-pointer rounded px-2 py-1.5 text-left hover:underline focus-visible:outline-2 focus-visible:outline-teal-600';
@endphp
<details data-popover class="relative">
        <summary class="cursor-pointer list-none rounded-md px-2.5 py-1.5 hover:underline focus-visible:outline-2 focus-visible:outline-teal-600 [&::-webkit-details-marker]:hidden">{{ __('More') }}</summary>
        <div class="reader-panel absolute right-0 z-20 mt-2 w-64 rounded-lg border p-2 shadow-lg">
            @if ($manage)
                <a href="{{ route('items.images', $item) }}" class="{{ $row }}">{{ __('Manage images') }}</a>
            @endif
            @if (! $pending && ($hasImages ?? false))
                <form method="post" action="{{ route('items.images.destroy', $item) }}" class="m-0" data-confirm="{{ __('Remove all images from this article? The text, highlights and notes stay. This cannot be undone.') }}">
                    @csrf
                    @method('delete')
                    <input type="hidden" name="return" value="reader">
                    <button type="submit" class="{{ $row }}">{{ __('Remove all images') }}</button>
                </form>
            @endif
            @if (! $pending && ! $item->hasNoPage())
                <form method="post" action="{{ route('items.retry', $item) }}" class="m-0">
                    @csrf
                    <button type="submit" class="{{ $row }}">{{ $failed ? __('Try again') : __('Refresh article') }}</button>
                </form>
            @endif
            @if ($copies)
                @if ($item->page_copy_at)
                    <a href="{{ route('items.page', $item) }}" target="_blank" rel="noopener" class="{{ $row }}">{{ __('Original page copy, :date', ['date' => \App\Support\DisplayDate::long(\Illuminate\Support\Carbon::parse($item->page_copy_at))]) }}</a>
                @endif
                <form method="post" action="{{ route('items.page.store', $item) }}" class="m-0">
                    @csrf
                    <button type="submit" class="{{ $row }}">{{ $item->page_copy_at ? __('Copy the page again') : __('Keep a copy of the page') }}</button>
                </form>
                @if ($item->page_copy_at)
                    <form method="post" action="{{ route('items.page.destroy', $item) }}" class="m-0" data-confirm="{{ __('Delete the copy of the original page? If the page has gone, it cannot be copied again.') }}">
                        @csrf
                        @method('delete')
                        <button type="submit" class="{{ $row }}">{{ __('Delete copy') }}</button>
                    </form>
                @endif
            @endif
            @if ($screenshots)
                <form method="post" action="{{ route('items.screenshot', $item) }}" class="m-0">
                    @csrf
                    <button type="submit" class="{{ $row }}">{{ __('Capture screenshot preview') }}</button>
                </form>
            @endif
            @if ($books)
                <a href="{{ route('items.epub', $item) }}" data-no-progress class="{{ $row }}">{{ __('Download EPUB') }}</a>
                @if ($kindle->available() && $kindle->address())
                    <form method="post" action="{{ route('items.kindle', $item) }}" class="m-0">
                        @csrf
                        <button type="submit" class="{{ $row }}">{{ __('Send to Kindle') }}</button>
                    </form>
                @elseif ($kindle->available())
                    <a href="{{ route('settings.show', \App\Enums\SettingsSection::Kindle) }}" class="{{ $row }}">{{ __('Set up Send to Kindle') }}</a>
                @endif
            @endif
            <button type="button" class="{{ $row }}" data-open-details="edit-details">{{ __('Edit title, tags and lists') }}</button>
            <form method="post" action="{{ route('items.destroy', $item) }}" class="reader-border mt-2 border-t pt-2">
                @csrf
                @method('delete')
                <button type="submit" class="{{ $row }}">{{ __('Delete') }}</button>
            </form>
        </div>
    </details>
