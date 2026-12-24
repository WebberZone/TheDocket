@props(['area', 'title'])
<div class="flex items-center gap-2.5">
    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md {{ $area->chip() }}">
        <x-icon :name="$area->icon()" class="h-4 w-4" />
    </span>
    <h2 {{ $attributes->class('text-lg font-semibold') }}>{{ $title }}</h2>
</div>
