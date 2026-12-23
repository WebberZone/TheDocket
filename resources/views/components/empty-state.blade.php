@props(['area', 'message'])
<div class="flex flex-col items-center gap-2 py-6 text-center">
    <span class="flex h-10 w-10 items-center justify-center rounded-full {{ $area->chip() }}">
        <x-icon :name="$area->icon()" />
    </span>
    <p class="text-sm text-slate-600">{{ $message }}</p>
</div>
