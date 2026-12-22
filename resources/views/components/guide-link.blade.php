@props(['slug'])
<a href="{{ \App\Support\Guide::url($slug) }}" target="_blank" rel="noopener noreferrer" {{ $attributes->class('text-sm font-medium text-teal-800 underline underline-offset-2') }}>{{ $slot->isEmpty() ? __('Guide') : $slot }}</a>
