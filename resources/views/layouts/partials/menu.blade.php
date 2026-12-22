{{-- Both copies of the menu: see App\Support\Navigation. --}}
@foreach ($navigation as $key => $group)
    @if ($group['label'] === null)
        <ul>
            @foreach ($group['items'] as $item)
                @include('layouts.partials.menu-item')
            @endforeach
        </ul>
    @else
        <details class="group/nav mt-1" data-nav-group="{{ $key }}" @if ($group['open']) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-3 rounded-lg px-3 py-1 text-xs font-semibold uppercase leading-5 tracking-wide text-slate-400 hover:bg-slate-800/60 hover:text-white [&::-webkit-details-marker]:hidden">
                <span class="flex w-5 justify-center"><x-icon name="chevron-right" class="h-3.5 w-3.5 transition-transform group-open/nav:rotate-90" /></span>
                <span class="flex-1">{{ __($group['label']) }}</span>
                @if ($group['count'] > 0)
                    <span class="rounded-full bg-slate-800 px-2 text-xs font-semibold text-slate-300 group-open/nav:hidden">{{ $group['count'] }}</span>
                @endif
            </summary>
            <ul>
                @foreach ($group['items'] as $item)
                    @include('layouts.partials.menu-item')
                @endforeach
            </ul>
        </details>
    @endif
@endforeach
