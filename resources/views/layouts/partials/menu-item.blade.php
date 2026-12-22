<li>
    <x-sidebar-link :href="route($item['route'], $item['parameters'] ?? [])" :active="$item['active']" class="py-1">
        <x-slot name="icon">
            <x-icon :name="$item['icon']" :class="'h-5 w-5 shrink-0 '.($item['accent'] ?? 'text-slate-400')" />
        </x-slot>
        <span class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
        @if (! empty($item['count']))
            <span class="rounded-full bg-slate-800 px-2 text-xs font-semibold text-slate-300">{{ $item['count'] }}</span>
        @endif
    </x-sidebar-link>
    @if (! empty($item['children']))
        <ul>
            @foreach ($item['children'] as $child)
                <li>
                    <x-sidebar-link :href="route($child['route'], $child['parameters'] ?? [])" :active="$child['active'] ?? false" class="py-0.5">
                        <span class="ml-8 min-w-0 flex-1 truncate text-[13px]">{{ $child['label'] }}</span>
                    </x-sidebar-link>
                </li>
            @endforeach
        </ul>
    @endif
</li>
