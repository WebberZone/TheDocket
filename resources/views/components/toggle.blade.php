@props(['name', 'id' => null, 'value' => '1', 'fallback' => null, 'checked' => false])

{{-- An on/off switch: a native checkbox drawn as a toggle, so forms, keyboard
     and screen readers behave as before. Pass fallback="0" to submit "0" when off. --}}
@if ($fallback !== null)
    <input type="hidden" name="{{ $name }}" value="{{ $fallback }}">
@endif
<input type="checkbox" id="{{ $id ?? $name }}" name="{{ $name }}" value="{{ $value }}" role="switch" @checked($checked)
    {{ $attributes->class([
        'relative h-6 w-11 shrink-0 cursor-pointer appearance-none rounded-full bg-slate-500 transition-colors',
        'checked:bg-teal-700 checked:bg-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 disabled:cursor-not-allowed disabled:opacity-50',
        "after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-(--color-white) after:shadow after:transition-transform after:content-['']",
        'checked:after:translate-x-5',
    ]) }}>
