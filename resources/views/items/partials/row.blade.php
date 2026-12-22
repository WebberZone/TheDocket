@php
    /** @var \App\Models\Item $item */
    $previewPath = $item->screenshot_path ?: $item->lead_image_path;
    $previewUrl = $previewPath ? app(\App\Services\ThumbnailService::class)->url($item, $previewPath) : asset('images/preview-placeholder.svg');
@endphp
<li @class(['flex min-w-0', 'flex-col rounded-xl border border-slate-200 bg-white shadow-sm' => $grid, 'gap-3 px-4 py-4 sm:px-5' => ! $grid]) data-shortcut-row>
    {{-- The selection box stays the first checkbox in the row: the "t" shortcut takes it. --}}
    <div class="{{ $grid ? 'relative' : 'pt-1' }}">
        <label class="{{ $grid ? 'absolute left-2 top-2 flex rounded-md bg-white/95 p-2 shadow-sm' : 'flex' }}">
            <input type="checkbox" name="ids[]" value="{{ $item->id }}" form="bulk" x-model="selected"
                aria-label="{{ __('Select :title', ['title' => $item->displayTitle()]) }}"
                class="rounded border-slate-300 text-teal-700 focus:ring-teal-500">
        </label>
        @if ($grid)
            <a href="{{ route('items.show', $item) }}" class="block" tabindex="-1" aria-hidden="true">
                <img src="{{ $previewUrl }}" alt="" loading="lazy" class="aspect-[7/5] w-full rounded-t-xl bg-slate-100 object-cover">
            </a>
        @endif
    </div>

    <div @class(['min-w-0 flex-1', 'p-4' => $grid])>
        @include('items.partials.body')
    </div>

    @unless ($grid)
        <a href="{{ route('items.show', $item) }}" class="block shrink-0" tabindex="-1" aria-hidden="true">
            <img src="{{ $previewUrl }}" alt="" loading="lazy" class="h-16 w-20 rounded-md object-cover sm:h-20 sm:w-28">
        </a>
    @endunless
</li>
