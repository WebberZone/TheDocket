@props(['area', 'href', 'label', 'value'])
<a href="{{ $href }}" class="flex h-full items-center gap-4 rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200 hover:ring-teal-500">
    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg {{ $area->chip() }}">
        <x-icon :name="$area->icon()" class="h-6 w-6" />
    </span>
    <span class="min-w-0">
        <span class="block text-sm font-medium text-slate-600">{{ $label }}</span>
        <span @class(['mt-1 block font-semibold leading-9', 'text-3xl/9' => is_int($value), 'text-base/9 text-teal-800' => ! is_int($value)])>{{ $value }}</span>
    </span>
</a>
