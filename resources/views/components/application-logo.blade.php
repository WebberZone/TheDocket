@props(['place' => 'page'])
@if ($logo = \App\Support\Branding::logo($place))
<img src="{{ $logo }}" alt="" {{ $attributes->class(['object-contain', 'brand-plate rounded-lg' => $place !== 'menu']) }}>
@else
<svg viewBox="0 0 512 512" xmlns="http://www.w3.org/2000/svg" {{ $attributes }}>
    <rect width="512" height="512" rx="96" fill="#f7f2e9" />
    <path d="M80 64h150c133 0 218 79 218 184v16c0 105-85 184-218 184H80V64Z" fill="#0f3d3e" />
    <path d="M160 144h136l48 48v64c0 63-42 112-112 112h-72V144Z" fill="#f7f2e9" />
    <path d="M296 144v48h48z" fill="#8ce2b8" />
    <path d="M198 224h108M198 270h108M198 316h78" fill="none" stroke="#26a879" stroke-linecap="round" stroke-width="18" />
</svg>
@endif
