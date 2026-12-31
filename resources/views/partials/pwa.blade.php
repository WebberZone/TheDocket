{{-- PWA: manifest + icons + service worker registration. --}}
@php($icons = \App\Support\Branding::icons())
<link rel="manifest" href="{{ route('manifest', [], false) }}">
<meta name="theme-color" content="{{ \App\Support\Branding::themeColor() }}">
<meta name="mobile-web-app-capable" content="yes">
<link rel="icon" href="{{ $icons['icon'] }}" media="(prefers-color-scheme: light)">
<link rel="icon" href="{{ $icons['icon_dark'] }}" media="(prefers-color-scheme: dark)">
<link rel="apple-touch-icon" href="{{ $icons['touch'] }}">
<meta name="apple-mobile-web-app-capable" content="yes">
@auth
    {{-- Logged in: resources/js/offline.js keeps the offline copies in step. --}}
    <meta name="docket-offline" content="{{ route('offline.articles', [], false) }}">
@endauth
{{-- A new address when these files change, so a proxy that keeps them for long cannot serve the old ones. --}}
@php($worker = '/sw.js?v='.hash('crc32b', (string) @file_get_contents(public_path('sw.js')).@file_get_contents(public_path('offline.js')).@file_get_contents(public_path('offline.html'))))
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => navigator.serviceWorker.register('{{ $worker }}'));
    }
</script>
