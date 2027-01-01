@php
    $failed = $item->fetch_status === \App\Enums\FetchStatus::Failed;
    // fetched_at is only set by a successful fetch, so a failed item that
    // has one still has its saved copy (lists don't load article bodies).
    $refreshFailed = $failed && $item->fetched_at !== null;
    $pending = $item->fetch_status === \App\Enums\FetchStatus::Pending;
    $noArticle = $item->fetch_status === \App\Enums\FetchStatus::NoArticle;
@endphp
<a href="{{ route('items.show', $item) }}" data-shortcut-open class="block font-semibold text-slate-900 hover:text-teal-800">
    {{ $item->displayTitle() }}
</a>

@isset($snippets[$item->id])
    <p class="mt-1 text-sm text-slate-600">{{ $snippets[$item->id] }}</p>
@endisset

<div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
    <span>{{ $item->sourceName() }}</span>
    @if ($item->reading_time > 0)
        <span aria-hidden="true">·</span>
        <span>{{ trans_choice(':count min|:count min', $item->reading_time) }}</span>
    @endif
    <span aria-hidden="true">·</span>
    <time datetime="{{ $item->added_at?->toIso8601String() }}" title="{{ \App\Support\DisplayDate::time($item->added_at) }}">
        {{ $item->added_at?->diffForHumans() }}
    </time>
    @if ($item->read_progress > 0.02 && $item->read_progress < 0.98)
        <span aria-hidden="true">·</span>
        <span>{{ __(':percent% read', ['percent' => (int) round($item->read_progress * 100)]) }}</span>
    @endif
    @if ($pending)
        <span class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{{ __('Fetching…') }}</span>
    @elseif ($failed)
        <span class="rounded bg-amber-100 px-1.5 py-0.5 font-medium text-amber-800" title="{{ $item->fetchProblem() }}">
            {{ $refreshFailed ? __('Refresh failed') : __('Could not fetch') }}
        </span>
    @elseif ($noArticle)
        <span class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{{ $item->fetch_error ? __('No article text') : __('Link only') }}</span>
    @endif
    @if ($item->isArchived())
        <span class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{{ __('Archived') }}</span>
    @endif
    @if ($notesOn && $item->note !== null)
        <span class="inline-flex items-center gap-1 rounded bg-yellow-50 px-1.5 py-0.5 font-medium text-yellow-800">
            <x-icon :name="\App\Enums\Area::Notes->icon()" class="h-3.5 w-3.5" />
            {{ __('Note') }}
        </span>
    @endif
    @if ($remindersOn && $item->remind_on !== null)
        <span class="inline-flex items-center gap-1 rounded bg-orange-50 px-1.5 py-0.5 font-medium text-orange-800">
            <x-icon name="bell" class="h-3.5 w-3.5" />
            <span class="sr-only">{{ __('Reminder:') }}</span>
            <time datetime="{{ $item->remind_on->toDateString() }}">{{ $item->remind_on->isSameDay(\App\Support\DisplayDate::today()) ? __('Today') : $item->remind_on->format('M j') }}</time>
            <form method="post" action="{{ route('items.unremind', $item) }}" class="flex">
                @csrf
                @method('delete')
                <button type="submit" class="cursor-pointer rounded hover:text-orange-950" title="{{ __('Clear reminder') }}">
                    <x-icon name="x-mark" class="h-3.5 w-3.5" /><span class="sr-only">{{ __('Clear reminder') }}</span>
                </button>
            </form>
        </span>
    @endif
</div>

@if ($item->excerpt)
    <p class="mt-2 line-clamp-2 text-sm text-slate-600">{{ $item->excerpt }}</p>
@endif

@if ($failed && $item->fetch_error)
    <p class="mt-2 text-sm text-amber-800">{{ $refreshFailed ? __('Your saved copy is still available.') : __('Your link is saved.') }} {{ $item->fetchProblem() }}</p>
    @if ($item->fetchProblem() !== $item->fetch_error)
        <details class="mt-1 text-xs text-slate-600">
            <summary>{{ __('Details') }}</summary>
            <p class="mt-1 break-all">{{ $item->fetch_error }}</p>
        </details>
    @endif
@endif

@if ($item->tags->isNotEmpty())
    <div class="mt-2 flex flex-wrap gap-1.5">
        @foreach ($item->tags as $tag)
            <a href="{{ route('items.tagged', $tag) }}"
                class="inline-flex min-h-6 items-center rounded-full bg-teal-50 px-2 py-0.5 text-xs font-medium text-teal-800 hover:bg-teal-100">{{ $tag->name }}</a>
        @endforeach
    </div>
@endif

@php
    // A grid card has room for one row of icons, at its foot.
    $action = $grid ? 'flex h-9 w-9 cursor-pointer items-center justify-center rounded-md hover:bg-slate-100' : 'min-h-8 px-1';
@endphp
@if ($grid && $failed)
    <div class="mt-3 flex flex-wrap gap-x-4 text-sm">
        @include('items.partials.failed-actions')
    </div>
@endif
<div @class(['flex items-center text-sm', 'mt-auto justify-between gap-1 pt-3' => $grid, 'mt-3 flex-wrap gap-x-1 gap-y-2 sm:gap-x-4' => ! $grid])>
    @if ($remindersOn)
        <x-remind-menu :item="$item" class="text-slate-600" />
    @endif

    @php($archiveLabel = $item->isArchived() ? __('Move to Inbox') : __('Archive this'))
    <form method="post" action="{{ $item->isArchived() ? route('items.archive.destroy', $item) : route('items.archive.store', $item) }}" data-shortcut="archive" data-other-label="{{ $item->isArchived() ? __('Archive this') : __('Move to Inbox') }}">
        @csrf
        @if ($item->isArchived())
            @method('delete')
        @endif
        <button type="submit" class="{{ $action }} text-slate-600 hover:text-teal-800" @if ($grid) title="{{ $archiveLabel }}" @endif>
            @if ($grid)
                <x-icon :name="$item->isArchived() ? \App\Enums\Area::Inbox->icon() : 'archive-box'" /><span class="sr-only">{{ $archiveLabel }}</span>
            @else
                <x-icon :name="$item->isArchived() ? \App\Enums\Area::Inbox->icon() : 'archive-box'" class="h-5 w-5 sm:hidden" /><span class="max-sm:sr-only">{{ $archiveLabel }}</span>
            @endif
        </button>
    </form>

    <form method="post" action="{{ $item->is_favourite ? route('items.favourite.destroy', $item) : route('items.favourite.store', $item) }}" data-shortcut="favourite" data-other-label="{{ $grid ? __('Favorite') : ($item->is_favourite ? __('☆ Favorite') : __('★ Favorite')) }}">
        @csrf
        @if ($item->is_favourite)
            @method('delete')
        @endif
        <button type="submit" class="{{ $action }} {{ $item->is_favourite ? 'text-amber-600' : 'text-slate-600' }} hover:text-teal-800"
            aria-pressed="{{ $item->is_favourite ? 'true' : 'false' }}" @if ($grid) title="{{ __('Favorite') }}" @endif>
            @if ($grid)
                <x-icon name="star" @class(['h-5 w-5', 'fill-current' => $item->is_favourite]) /><span class="sr-only">{{ __('Favorite') }}</span>
            @else
                <x-icon name="star" @class(['h-5 w-5 sm:hidden', 'fill-current' => $item->is_favourite]) /><span class="max-sm:sr-only">{{ $item->is_favourite ? __('★ Favorite') : __('☆ Favorite') }}</span>
            @endif
        </button>
    </form>

    @if (! $grid && $failed)
        @include('items.partials.failed-actions')
    @endif

    @unless ($item->hasNoPage())
        <a href="{{ $item->originalUrl() }}" target="_blank" rel="noopener noreferrer"
            class="{{ $grid ? '' : 'inline-flex items-center' }} {{ $action }} text-slate-600 hover:text-teal-800" @if ($grid) title="{{ __('Original') }}" @endif>
            @if ($grid)
                <x-icon name="arrow-top-right-on-square" /><span class="sr-only">{{ __('Original') }}</span>
            @else
                <x-icon name="arrow-top-right-on-square" class="h-5 w-5 sm:hidden" /><span class="max-sm:sr-only">{{ __('Original') }} ↗</span>
            @endif
        </a>
    @endunless

    <form method="post" action="{{ route('items.destroy', $item) }}" class="{{ $grid ? '' : 'ml-auto' }}" data-shortcut="delete">
        @csrf
        @method('delete')
        <button type="submit" class="{{ $action }} text-slate-600 hover:text-red-700" @if ($grid) title="{{ __('Delete') }}" @endif>
            @if ($grid)
                <x-icon name="trash" /><span class="sr-only">{{ __('Delete') }}</span>
            @else
                <x-icon name="trash" class="h-5 w-5 sm:hidden" /><span class="max-sm:sr-only">{{ __('Delete') }}</span>
            @endif
        </button>
    </form>
</div>
