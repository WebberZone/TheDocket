{{-- Grid or list, as submit buttons of the surrounding form. --}}
@props(['name', 'layout', 'label'])
<div {{ $attributes->class('flex rounded-md border border-slate-300 bg-white p-0.5') }} role="group" aria-label="{{ $label }}">
    @foreach (['grid' => ['squares-2x2', __('Grid')], 'list' => ['list-bullet', __('List')]] as $value => [$icon, $text])
        <button type="submit" name="{{ $name }}" value="{{ $value }}" aria-pressed="{{ $layout === $value ? 'true' : 'false' }}"
            @class(['flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded px-2 py-1.5 text-sm', 'bg-teal-50 font-semibold text-teal-900' => $layout === $value, 'text-slate-600 hover:bg-slate-50' => $layout !== $value])>
            <x-icon :name="$icon" class="h-4 w-4" />{{ $text }}
        </button>
    @endforeach
</div>
