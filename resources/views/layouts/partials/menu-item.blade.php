<li @class(['docket-menu-branch' => $nested])>
    <x-sidebar-link :href="route($item['route'], $item['parameters'] ?? [])" :active="$item['active']">
        @if (! $nested)
            <x-slot name="icon">
                <x-icon :name="$item['icon'] ?? 'squares-2x2'" :class="'h-5 w-5 shrink-0 '.($item['accent'] ?? 'text-slate-400')" />
            </x-slot>
        @endif
        <span class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
        @if (isset($item['count']))
            <span data-nav-count="{{ $item['route'] }}" @if ($item['count'] === 0) hidden @endif class="rounded-full bg-white/15 px-2 text-xs font-semibold leading-5 text-slate-200">{{ $item['count'] }}</span>
        @endif
    </x-sidebar-link>
</li>
