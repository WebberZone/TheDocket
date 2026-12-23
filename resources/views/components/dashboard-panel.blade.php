{{-- One dashboard widget: heading row with an optional link at the right, then the content. --}}
@props(['area', 'title', 'headingId', 'href' => null, 'link' => null])
<section aria-labelledby="{{ $headingId }}" {{ $attributes->class('min-w-0 rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200 wrap-anywhere') }}>
    <div class="mb-4 flex items-center justify-between gap-4">
        <x-section-heading :area="$area" :title="$title" :id="$headingId" />
        @if ($href !== null)
            <a class="shrink-0 text-sm font-medium text-teal-800 underline" href="{{ $href }}">{{ $link }}</a>
        @endif
    </div>
    {{ $slot }}
</section>
