@props(['button' => 'rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50', 'grid' => 'flex flex-wrap gap-2'])

{{-- Handled by resources/js/theme.js; the choice applies to the whole app in this browser. --}}
<div {{ $attributes->class($grid) }} role="group" aria-label="{{ __('Theme') }}">
    @foreach (['system' => __('System'), 'light' => __('Light'), 'sepia' => __('Sepia'), 'dark' => __('Dark')] as $value => $label)
        <button type="button" data-theme-choice="{{ $value }}" aria-pressed="{{ \App\Support\Theme::current() === $value ? 'true' : 'false' }}"
            class="{{ $button }} aria-pressed:font-semibold aria-pressed:ring-2 aria-pressed:ring-teal-600">{{ $label }}</button>
    @endforeach
</div>
