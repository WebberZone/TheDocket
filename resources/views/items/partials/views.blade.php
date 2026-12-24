@php
    // Saved views, and this page's search, sort and state as a new one.
    $views = \App\Models\SavedView::query()->orderBy('name')->get(['id', 'name']);
    $filters = isset($savedView) ? ($savedView->filters ?? []) : match ($view) {
        'unread' => ['state' => 'inbox'],
        'archive' => ['state' => 'archive'],
        'favourites' => ['state' => 'favourites'],
        'tag' => ['state' => 'all', 'tag_ids' => [$tag?->id]],
        'list' => ['state' => 'all', 'list_id' => $list?->id],
        default => ['state' => 'all'],
    };
    $terms = trim(($filters['q'] ?? '').' '.($searchInput ?? $q));
    $save = request()->has('fetch') ? null : route('saved-views.index', array_filter(['q' => $terms, 'sort' => $sort] + $filters));
    $link = 'block w-full rounded px-2 py-1.5 text-left hover:bg-slate-100';
@endphp
@if ($save !== null || $views->isNotEmpty())
<details data-popover class="relative">
    <summary class="flex cursor-pointer list-none items-center gap-1 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 focus-visible:outline-2 focus-visible:outline-teal-600 [&::-webkit-details-marker]:hidden">
        {{ __('Views') }} <x-icon name="chevron-right" class="h-3.5 w-3.5 rotate-90" />
    </summary>
    <ul class="absolute left-0 z-20 mt-1 max-h-72 w-56 overflow-y-auto rounded-lg border border-slate-200 bg-white p-2 text-sm text-slate-800 shadow-lg">
        @foreach ($views as $entry)
            <li><a href="{{ route('saved-views.show', $entry->id) }}" class="{{ $link }} truncate">{{ $entry->name }}</a></li>
        @endforeach
        @if ($save !== null)
            <li @class(['mt-1 border-t border-slate-200 pt-1' => $views->isNotEmpty()])><a href="{{ $save }}" class="{{ $link }}">{{ __('Save this view') }}</a></li>
        @endif
        @if ($views->isNotEmpty())
            <li><a href="{{ route('saved-views.index') }}" class="{{ $link }}">{{ __('Manage views') }}</a></li>
        @endif
    </ul>
</details>
@endif
