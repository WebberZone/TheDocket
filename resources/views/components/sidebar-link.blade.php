@props(['href', 'active' => false])

<a href="{{ $href }}" @if ($active) aria-current="page" @endif {{ $attributes->merge([
    'class' => ($active
        ? 'bg-slate-800 text-white '
        : 'text-slate-300 hover:bg-slate-800/60 hover:text-white ')
        .'group flex items-center gap-3 rounded-lg px-3 text-sm font-medium leading-5 transition-colors',
]) }}>
    {{ $icon ?? '' }}
    {{ $slot }}
</a>
