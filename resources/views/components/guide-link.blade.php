@props(['slug', 'anchor' => null])
@if ($url = \App\Support\Branding::guideUrl($slug))
<a href="{{ $url }}{{ $anchor === null ? '' : '#'.$anchor }}" target="_blank" rel="noopener noreferrer" {{ $attributes->class('text-sm font-medium text-teal-800 underline underline-offset-2') }}>{{ $slot->isEmpty() ? __('Guide') : $slot }}</a>
@endif
