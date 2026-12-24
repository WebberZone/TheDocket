@props(['href', 'active' => false])

<a href="{{ $href }}" @if ($active) aria-current="page" @endif {{ $attributes->merge([
    'class' => ($active
        ? 'bg-white/10 text-white '
        : 'text-slate-300 hover:bg-white/5 hover:text-white ')
        .'group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium leading-5 transition-colors',
]) }}>
    {{ $icon ?? '' }}
    {{ $slot }}
</a>
