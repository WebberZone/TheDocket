{{-- Both copies of the menu: see App\Support\Navigation. --}}
<div class="space-y-1">
    @foreach ($navigation as $key => $group)
        @if ($group['label'] === null)
            <ul class="space-y-1">
                @foreach ($group['items'] as $item)
                    @include('layouts.partials.menu-item', ['nested' => false])
                @endforeach
            </ul>
        @else
            <details class="group/nav" data-nav-group="{{ $key }}" @if ($group['open']) open @endif>
                <summary class="flex cursor-pointer list-none items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium leading-5 {{ $group['open'] ? 'text-white' : 'text-slate-300' }} transition-colors hover:bg-white/5 hover:text-white [&::-webkit-details-marker]:hidden">
                    <x-icon :name="$group['icon'] ?? 'squares-2x2'" :class="'h-5 w-5 shrink-0 '.($group['accent'] ?? 'text-slate-400')" />
                    <span class="min-w-0 flex-1">{{ __($group['label']) }}</span>
                    @if ($group['count'] > 0)
                        <span class="rounded-full bg-white/15 px-2 text-xs font-semibold leading-5 text-slate-200 group-open/nav:hidden">{{ $group['count'] }}</span>
                    @endif
                    <x-icon name="chevron-right" class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-open/nav:rotate-90" />
                </summary>
                <ul class="mt-1 space-y-1">
                    @foreach ($group['items'] as $item)
                        @include('layouts.partials.menu-item', ['nested' => true])
                    @endforeach
                </ul>
            </details>
        @endif
    @endforeach
</div>
