{{-- The heading of a main screen: its area's tinted icon beside the title, with any extras below. --}}
@props(['area', 'title' => null, 'description' => null, 'guide' => null])
@php $guide ??= \App\Support\Guide::PAGES[$area->value] ?? null; @endphp
@once
    @push('page-title'){{ trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $title), ENT_QUOTES))) }} — @endpush
@endonce
<div class="flex min-w-0 items-start gap-3">
    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $area->chip() }}">
        <x-icon :name="$area->icon()" />
    </span>
    <div class="min-w-0">
        <div class="flex flex-wrap items-baseline gap-x-3">
            <h1 class="text-xl font-semibold leading-tight text-slate-800 wrap-anywhere">{{ $title }}</h1>
            @if ($guide !== null)
                <x-guide-link :slug="$guide" />
            @endif
        </div>
        @if ($description !== null)
            <p class="mt-1 max-w-4xl text-pretty text-sm text-slate-600">{{ $description }}</p>
        @endif
        {{ $slot }}
    </div>
</div>
