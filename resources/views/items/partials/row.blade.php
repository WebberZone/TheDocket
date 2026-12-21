@php
    /** @var \App\Models\Item $item */
    $failed = $item->fetch_status === \App\Enums\FetchStatus::Failed;
    // fetched_at is only set by a successful fetch, so a failed item that
    // has one still has its saved copy (lists don't load article bodies).
    $refreshFailed = $failed && $item->fetched_at !== null;
    $pending = $item->fetch_status === \App\Enums\FetchStatus::Pending;
    $noArticle = $item->fetch_status === \App\Enums\FetchStatus::NoArticle;
    $previewPath = $item->screenshot_path ?: $item->lead_image_path;
    $previewUrl = $previewPath ? app(\App\Services\ThumbnailService::class)->url($item, $previewPath) : asset('images/preview-placeholder.svg');
@endphp
<li class="flex gap-3 px-4 py-4 sm:px-5" data-shortcut-row>
    <div class="pt-1">
        <input type="checkbox" name="ids[]" value="{{ $item->id }}" form="bulk" x-model="selected"
            aria-label="{{ __('Select :title', ['title' => $item->displayTitle()]) }}"
            class="rounded border-slate-300 text-teal-700 focus:ring-teal-500">
    </div>

    <div class="min-w-0 flex-1">
        <a href="{{ route('items.show', $item) }}" data-shortcut-open class="block font-semibold text-slate-900 hover:text-teal-800">
            {{ $item->displayTitle() }}
        </a>

        <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
            <span>{{ $item->site_name ?: $item->host() }}</span>
            @if ($item->reading_time > 0)
                <span aria-hidden="true">·</span>
                <span>{{ trans_choice(':count min|:count min', $item->reading_time) }}</span>
            @endif
            <span aria-hidden="true">·</span>
            <time datetime="{{ $item->added_at?->toIso8601String() }}" title="{{ $item->added_at?->format('j F Y, H:i') }}">
                {{ $item->added_at?->diffForHumans() }}
            </time>
            @if ($item->read_progress > 0.02 && $item->read_progress < 0.98)
                <span aria-hidden="true">·</span>
                <span>{{ __(':percent% read', ['percent' => (int) round($item->read_progress * 100)]) }}</span>
            @endif
            @if ($pending)
                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{{ __('Fetching…') }}</span>
            @elseif ($failed)
                <span class="rounded bg-amber-100 px-1.5 py-0.5 font-medium text-amber-800" title="{{ $item->fetch_error }}">
                    {{ $refreshFailed ? __('Refresh failed') : __('Could not fetch') }}
                </span>
            @elseif ($noArticle)
                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{{ __('Link only') }}</span>
            @endif
            @if ($item->isArchived())
                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-600">{{ __('Archived') }}</span>
            @endif
        </div>

        @if ($item->excerpt)
            <p class="mt-2 line-clamp-2 text-sm text-slate-600">{{ $item->excerpt }}</p>
        @endif

        @if ($failed && $item->fetch_error)
            <p class="mt-2 text-sm text-amber-800">{{ $refreshFailed ? __('Your saved copy is still available.') : __('Your link is saved.') }} {{ $item->fetch_error }}</p>
        @endif

        @if ($item->tags->isNotEmpty())
            <div class="mt-2 flex flex-wrap gap-1.5">
                @foreach ($item->tags as $tag)
                    <a href="{{ route('items.tagged', $tag) }}"
                        class="inline-flex min-h-6 items-center rounded-full bg-teal-50 px-2 py-0.5 text-xs font-medium text-teal-800 hover:bg-teal-100">{{ $tag->name }}</a>
                @endforeach
            </div>
        @endif

        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
            @if ($item->isArchived())
                <form method="post" action="{{ route('items.archive.destroy', $item) }}" data-shortcut="archive">
                    @csrf
                    @method('delete')
                    <button type="submit" class="min-h-8 px-1 text-slate-600 hover:text-teal-800">{{ __('Move to Inbox') }}</button>
                </form>
            @else
                <form method="post" action="{{ route('items.archive.store', $item) }}" data-shortcut="archive">
                    @csrf
                    <button type="submit" class="min-h-8 px-1 text-slate-600 hover:text-teal-800">{{ __('Archive this') }}</button>
                </form>
            @endif

            <form method="post" action="{{ $item->is_favourite ? route('items.favourite.destroy', $item) : route('items.favourite.store', $item) }}" data-shortcut="favourite">
                @csrf
                @if ($item->is_favourite)
                    @method('delete')
                @endif
                <button type="submit" class="min-h-8 px-1 {{ $item->is_favourite ? 'text-amber-600' : 'text-slate-600' }} hover:text-teal-800"
                    aria-pressed="{{ $item->is_favourite ? 'true' : 'false' }}">
                    {{ $item->is_favourite ? __('★ Favourite') : __('☆ Favourite') }}
                </button>
            </form>

            @if ($failed)
                @if (! $refreshFailed)
                    <form method="post" action="{{ route('items.keep-link', $item) }}">
                        @csrf
                        <button type="submit" class="min-h-8 px-1 text-slate-600 hover:text-teal-800">{{ __('Keep as link') }}</button>
                    </form>
                @endif
                <form method="post" action="{{ route('items.retry', $item) }}">
                    @csrf
                    <button type="submit" class="min-h-8 px-1 text-slate-600 hover:text-teal-800">{{ __('Try again') }}</button>
                </form>
            @endif

            <a href="{{ $item->originalUrl() }}" target="_blank" rel="noopener noreferrer"
                class="inline-flex min-h-8 items-center px-1 text-slate-600 hover:text-teal-800">{{ __('Original') }} ↗</a>

            <form method="post" action="{{ route('items.destroy', $item) }}" data-shortcut="delete"
                data-confirm="{{ __('Delete this item? This cannot be undone.') }}">
                @csrf
                @method('delete')
                <button type="submit" class="min-h-8 px-1 text-slate-600 hover:text-red-700">{{ __('Delete') }}</button>
            </form>
        </div>
    </div>

    <a href="{{ route('items.show', $item) }}" class="block shrink-0" tabindex="-1" aria-hidden="true">
        <img src="{{ $previewUrl }}" alt=""
            loading="lazy" class="h-16 w-20 rounded-md object-cover sm:h-20 sm:w-28">
    </a>
</li>
