@php
    /** @var \App\Models\Item $item */
    $failed = $item->fetch_status === \App\Enums\FetchStatus::Failed;
    $pending = $item->fetch_status === \App\Enums\FetchStatus::Pending;
    $noArticle = $item->fetch_status === \App\Enums\FetchStatus::NoArticle;
    $features = app(\App\Services\Features::class);
    $pdfs = $features->enabled(\App\Enums\Feature::Pdfs);
    $kindle = app(\App\Services\Epub\Kindle::class);
@endphp
<!DOCTYPE html>
<html lang="{{ $item->language ?: str_replace('_', '-', app()->getLocale()) }}" class="reader {{ \App\Support\Theme::htmlClass() }} font-family-serif">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="same-origin">

    <title>{{ $item->displayTitle() }} — {{ \App\Support\Branding::name() }}</title>

    {{-- Font and size before first paint. Mirrors resources/js/reader.js. --}}
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        (function () {
            var p = { family: 'serif', size: 20, width: 'normal', spacing: 'normal' };
            try { Object.assign(p, JSON.parse(localStorage.getItem('docket.reader') || '{}')); } catch (e) {}
            var r = document.documentElement;
            {{-- An offline copy may carry the theme of the day it was saved. --}}
            var t = document.cookie.match(/(?:^|; )docket_theme=(system|light|sepia|dark)/);
            if (t) { r.classList.remove('theme-system', 'theme-light', 'theme-sepia', 'theme-dark'); r.classList.add('theme-' + t[1]); }
            r.classList.remove('font-family-serif');
            r.classList.add('font-family-' + p.family);
            r.style.setProperty('--reader-size', p.size + 'px');
            r.classList.add('reader-width-' + p.width, 'reader-spacing-' + p.spacing);
        })();
    </script>


    @include('partials.pwa')

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @include('partials.brand-styles')
</head>

<body class="min-h-full antialiased" x-data="reader"
    @include('partials.tag-picker-text')
    data-progress-url="{{ route('items.progress', $item) }}" data-progress="{{ (float) $item->read_progress }}" @if ($prefetched ?? false) data-prefetched @endif>

    <a href="#main-content" class="sr-only fixed left-4 top-4 z-50 rounded-md bg-white px-4 py-3 font-semibold text-slate-900 shadow focus:not-sr-only focus:fixed focus:outline focus:outline-2 focus:outline-offset-2 focus:outline-teal-700">{{ __('Skip to main content') }}</a>

    {{-- Top bar --}}
    <div x-data="navigation" class="min-h-full">
        <x-app-navigation :current-item="$item" />
        <div class="lg:pl-60">
    <section aria-label="Reader controls" class="reader-bar sticky top-0 z-30 border-b font-sans backdrop-blur">
        <div class="mx-auto flex h-14 max-w-3xl items-center justify-between gap-2 px-4">
            <a href="{{ route($item->isArchived() ? 'items.archive' : 'items.index') }}"
                class="reader-muted flex items-center gap-1 text-sm hover:underline hover:underline-offset-2">
                <span aria-hidden="true">←</span> {{ __('Back') }}
            </a>

            <div class="flex items-center gap-1 text-sm">
                @if ($item->isArchived())
                    <form method="post" action="{{ route('items.archive.destroy', $item) }}" data-shortcut="archive">
                        @csrf
                        @method('delete')
                        <button type="submit" class="cursor-pointer rounded-md px-2.5 py-1.5 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600">{{ __('Move to Inbox') }}</button>
                    </form>
                @else
                    <form method="post" action="{{ route('items.archive.store', $item) }}" data-shortcut="archive">
                        @csrf
                        <input type="hidden" name="then" value="list">
                        <button type="submit" class="cursor-pointer rounded-md px-2.5 py-1.5 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600">{{ __('Archive this') }}</button>
                    </form>
                @endif

                <form method="post" action="{{ $item->is_favourite ? route('items.favourite.destroy', $item) : route('items.favourite.store', $item) }}" data-shortcut="favourite">
                    @csrf
                    @if ($item->is_favourite)
                        @method('delete')
                    @endif
                    <button type="submit" class="cursor-pointer rounded-md px-2.5 py-1.5 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600"
                        aria-pressed="{{ $item->is_favourite ? 'true' : 'false' }}"
                        title="{{ $item->is_favourite ? __('Remove from favorites') : __('Add to favorites') }}">
                        {{ $item->is_favourite ? '★' : '☆' }}<span class="sr-only">{{ __('Favorite') }}</span>
                    </button>
                </form>

                @if ($features->enabled(\App\Enums\Feature::Reminders))
                    <x-remind-menu :item="$item" align="right-0" panel="reader-panel" />
                @endif

                <div class="relative">
                    <button type="button" @click="panel = ! panel" :aria-expanded="panel"
                        aria-controls="reader-appearance-panel"
                        class="cursor-pointer rounded-md px-2.5 py-1.5 font-serif hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600" title="{{ __('Appearance') }}">
                        Aa<span class="sr-only">{{ __('Appearance') }}</span>
                    </button>

                    <div id="reader-appearance-panel" x-show="panel" x-cloak @click.outside="panel = false" @keydown.escape.window="closePanel()"
                        class="reader-panel absolute right-0 mt-2 w-64 space-y-4 rounded-lg border p-4 shadow-lg">
                        <div>
                            <p class="reader-muted mb-2 text-xs font-semibold uppercase tracking-wide">{{ __('Text size') }}</p>
                            <div class="flex items-center justify-between">
                                <button type="button" @click="setSize(-1)" aria-label="{{ __('Decrease text size') }}" class="reader-control rounded-md border px-3 py-1 text-sm">A−</button>
                                <span class="reader-muted text-sm" x-text="prefs.size + 'px'"></span>
                                <button type="button" @click="setSize(1)" aria-label="{{ __('Increase text size') }}" class="reader-control rounded-md border px-3 py-1 text-lg">A+</button>
                            </div>
                        </div>
                        <div>
                            <p class="reader-muted mb-2 text-xs font-semibold uppercase tracking-wide">{{ __('Typeface') }}</p>
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" @click="prefs.family = 'serif'" :aria-pressed="prefs.family === 'serif'" class="reader-control rounded-md border px-3 py-1.5 font-serif text-sm"
                                    :class="prefs.family === 'serif' && 'ring-2 ring-teal-600'">{{ __('Serif') }}</button>
                                <button type="button" @click="prefs.family = 'sans'" :aria-pressed="prefs.family === 'sans'" class="reader-control rounded-md border px-3 py-1.5 font-sans text-sm"
                                    :class="prefs.family === 'sans' && 'ring-2 ring-teal-600'">{{ __('Sans') }}</button>
                            </div>
                        </div>
                        <div>
                            <p class="reader-muted mb-2 text-xs font-semibold uppercase tracking-wide">{{ __('Line width') }}</p>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach (['narrow' => __('Narrow'), 'normal' => __('Normal'), 'wide' => __('Wide')] as $value => $label)
                                    <button type="button" @click="prefs.width = '{{ $value }}'" :aria-pressed="prefs.width === '{{ $value }}'" :class="prefs.width === '{{ $value }}' && 'ring-2 ring-teal-600'" class="reader-control rounded-md border px-2 py-1.5 text-sm">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <p class="reader-muted mb-2 text-xs font-semibold uppercase tracking-wide">{{ __('Line spacing') }}</p>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach (['tight' => __('Tight'), 'normal' => __('Normal'), 'relaxed' => __('Relaxed')] as $value => $label)
                                    <button type="button" @click="prefs.spacing = '{{ $value }}'" :aria-pressed="prefs.spacing === '{{ $value }}'" :class="prefs.spacing === '{{ $value }}' && 'ring-2 ring-teal-600'" class="reader-control rounded-md border px-2 py-1.5 text-sm">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <p class="reader-muted mb-2 text-xs font-semibold uppercase tracking-wide">{{ __('Theme') }}</p>
                            <x-theme-picker grid="grid grid-cols-2 gap-2" button="reader-control rounded-md border px-2 py-1.5 text-sm" />
                        </div>
                    </div>
                </div>

                @include('items.partials.more-menu')
            </div>
        </div>
    </section>

    <main id="main-content" tabindex="-1" class="mx-auto max-w-3xl px-5 pb-24 pt-8 sm:px-6">
        @if (session('status'))
            <div class="font-sans" role="status"><x-alert /></div>
        @endif
        @if (session('error'))
            <div class="font-sans"><x-alert type="error" :message="session('error')" /></div>
        @endif

        @if ($pending && $item->hasArticle() && ! session('status'))
            <p class="reader-panel reader-muted mb-6 rounded-lg border p-4 font-sans text-sm" role="status">
                {{ __(':app is fetching a fresh copy. The article below is your saved copy. Reload this page in about a minute to check for the update; some sites take longer.') }}
            </p>
        @endif

        <p x-show="offline" x-cloak class="reader-panel reader-muted mb-6 rounded-lg border p-4 font-sans text-sm" role="status">
            {{ __("You're offline, reading the copy saved on this device. Your place is kept and sent when you're back online; archiving, favorites and editing need a connection.") }}
        </p>

        <article>
            <header class="mb-8">
                <h1 data-listen-text class="reader-title text-3xl font-bold leading-tight sm:text-4xl">{{ $item->displayTitle() }}</h1>

                <p class="reader-muted mt-3 flex flex-wrap gap-x-2 font-sans text-sm">
                    @if ($item->hasNoPage())
                        <span>{{ $item->isEmailArticle() ? $item->site_name : __('Uploaded PDF') }}</span>
                    @else
                        <a href="{{ $item->originalUrl() }}" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2 hover:opacity-80">
                            {{ $item->sourceName() }} ↗
                        </a>
                    @endif
                    @if ($item->author)
                        <span aria-hidden="true">·</span><span>{{ $item->author }}</span>
                    @endif
                    @if ($item->published_at)
                        <span aria-hidden="true">·</span>
                        <time datetime="{{ $item->published_at->toIso8601String() }}">{{ \App\Support\DisplayDate::day($item->published_at) }}</time>
                    @endif
                    @if ($item->reading_time > 0)
                        <span aria-hidden="true">·</span><span>{{ trans_choice(':count min read|:count min read', $item->reading_time) }}</span>
                    @endif
                </p>

                @if ($item->screenshot_path)
                    {{-- Closed above an article, so the text starts on the first screen. --}}
                    <details class="mt-6" @if (! $item->hasArticle()) open @endif>
                        <summary class="reader-muted cursor-pointer font-sans text-sm">{{ __('Page screenshot preview') }}</summary>
                        <img src="{{ route('items.image', ['item' => $item, 'filename' => $item->screenshot_path], false) }}"
                            alt="{{ __('Browser screenshot preview of :title', ['title' => $item->displayTitle()]) }}"
                            class="mt-2 max-h-[32rem] w-full rounded-lg border border-slate-200 object-cover object-top">
                    </details>
                @endif

                @if ($item->tags->isNotEmpty())
                    <p class="mt-3 flex flex-wrap gap-1.5 font-sans">
                        @foreach ($item->tags as $tag)
                            <a href="{{ route('items.tagged', $tag) }}" class="reader-link reader-control inline-flex min-h-6 items-center rounded-full border px-2 py-0.5 text-xs">{{ $tag->name }}</a>
                        @endforeach
                    </p>
                @endif
            </header>

            {{-- What a job started from the More menu has to say stays in view. --}}
            @if ($item->page_copy_error && $features->enabled(\App\Enums\Feature::PageCopies))
                <p class="reader-muted mb-4 font-sans text-sm" role="status">{{ $item->page_copy_error }}</p>
            @endif
            @if ($features->enabled(\App\Enums\Feature::Screenshots) && $item->screenshot_status === 'pending')
                <p class="reader-muted mb-4 font-sans text-sm" role="status">{{ __('A screenshot is waiting to be captured. Reload this page later to check for it.') }}</p>
            @elseif ($features->enabled(\App\Enums\Feature::Screenshots) && $item->screenshot_status === 'failed')
                <p class="reader-muted mb-4 font-sans text-sm" role="status">{{ $item->screenshot_path ? __('The latest screenshot failed; the previous preview is still saved.') : __('The screenshot could not be captured. Your article and featured-image preview are unchanged.') }}</p>
            @endif

            @php
                $listening = $item->hasArticle() && $features->enabled(\App\Enums\Feature::Listen);
                $assistant = $features->enabled(\App\Enums\Feature::Ai) ? app(\App\Services\Ai\ArticleAssistant::class) : null;
                $offersAi = $assistant?->offers($item) ?? false;
                $hasPdf = $pdfs && $item->pdf_bytes > 0;
                // The no-article panel offers its own link.
                $offersOriginal = ! $item->hasNoPage() && ($item->hasArticle() || $item->pdf_bytes > 0 || $item->isMissingPdf());
            @endphp
            @if ($offersOriginal || $listening || $offersAi || $hasPdf)
                <div class="mb-6 flex flex-wrap items-start gap-3 font-sans text-sm">
                    @if ($offersOriginal)
                        <a href="{{ $item->originalUrl() }}" target="_blank" rel="noopener noreferrer" class="reader-action inline-flex items-center rounded-md border px-3 py-2 font-medium">{{ __('Open the original') }} ↗</a>
                    @endif
                    @if ($listening)
                        @include('items.partials.listen')
                    @endif
                    @if ($offersAi)
                        <form method="post" action="{{ route('items.ai.summary', $item) }}" class="m-0">
                            @csrf
                            @if ($item->ai_summary !== null)
                                <input type="hidden" name="again" value="1">
                            @endif
                            <button type="submit" class="reader-action rounded-md border px-3 py-2 font-medium">{{ $item->ai_summary === null ? __('Generate summary') : __('Generate summary again') }}</button>
                        </form>
                        <form method="post" action="{{ route('items.ai.tags', $item) }}" class="m-0">
                            @csrf
                            @if ($item->ai_tags !== null)
                                <input type="hidden" name="again" value="1">
                            @endif
                            <button type="submit" class="reader-action rounded-md border px-3 py-2 font-medium">{{ __('Suggest tags') }}</button>
                        </form>
                    @endif
                    @if ($hasPdf)
                        <a href="{{ route('items.pdf', $item) }}" target="_blank" rel="noopener" class="reader-action inline-flex items-center rounded-md border px-3 py-2 font-medium">{{ __('Open the PDF') }}</a>
                    @endif
                </div>
            @endif

            @if ($features->enabled(\App\Enums\Feature::Ai))
                @include('items.partials.ai')
            @endif

            @if ($features->enabled(\App\Enums\Feature::Notes))
                @include('items.partials.note')
            @endif

            @if ($item->link_broken_at !== null && $features->enabled(\App\Enums\Feature::LinkChecks))
                <p class="reader-panel mb-6 rounded-lg border p-4 font-sans text-sm">{{ __('The original page has stopped answering: :error', ['error' => $item->link_error]) }}</p>
            @endif

            @if ($pdfs && $item->pdf_bytes > 0 && $item->pdf_text_note !== null)
                <p class="reader-panel reader-muted mb-8 rounded-lg border p-4 font-sans text-sm" role="status">{{ $item->pdf_text_note }}</p>
            @elseif ($pdfs && $item->pdf_bytes > 0 && ! $item->hasArticle() && $item->pdf_hash !== $item->pdf_text_hash)
                <p class="reader-panel reader-muted mb-8 rounded-lg border p-4 font-sans text-sm" role="status" data-poll-reload>{{ __('The text of this PDF is being read. This page updates when it is ready.') }}</p>
            @endif

            @if ($item->isMissingPdf())
                <p class="reader-panel mb-8 rounded-lg border p-4 font-sans text-sm" role="status">{{ $pdfs
                    ? __('The PDF file is missing, as exports leave it out. Upload the same file again under Browser and phone to attach it.')
                    : __('The PDF file is missing, as exports leave it out.') }}</p>
            @endif

            @if ($item->hasArticle())
                @if ($item->refreshFailed())
                    <p class="reader-panel reader-muted mb-8 rounded-lg border p-4 font-sans text-sm" role="status">
                        {{ __('Could not refresh this article: :error You are reading the copy saved on :date.', [
                            'error' => rtrim((string) $item->fetchProblem(), '.').'.',
                            'date' => \App\Support\DisplayDate::long($item->fetched_at) ?? __('an earlier visit'),
                        ]) }}
                    </p>
                @endif
                <div class="reader-content" data-listen-text>
                    {!! $item->content_html !!}
                </div>
            @elseif ($item->pdf_bytes === 0 && ! $item->isMissingPdf())
                <div class="reader-panel rounded-lg border p-6 font-sans">
                    @if ($pending)
                        <p data-poll-reload>{{ __(':app is fetching this article. This page updates when it is ready; some sites take longer.') }}</p>
                    @elseif ($failed)
                        <p>{{ __('Your link is saved.') }}</p>
                        <p>{{ $item->fetchProblem() ?: __('The article could not be fetched.') }}</p>
                        <form method="post" action="{{ route('items.keep-link', $item) }}" class="my-3">
                            @csrf
                            <button type="submit" class="reader-action rounded-md border px-3 py-2 text-sm font-medium">{{ __('Keep as link') }}</button>
                        </form>
                    @elseif ($noArticle && $item->fetch_error)
                        <p>{{ $item->fetch_error }}</p>
                    @elseif ($noArticle)
                        <p>{{ __(':app saved this link without an article. Choose Refresh article to try fetching it later.') }}</p>
                    @endif

                    @if ($item->excerpt)
                        <p class="reader-muted mt-4">{{ $item->excerpt }}</p>
                    @endif

                    @unless ($item->hasNoPage())
                        <div class="mt-5 flex flex-wrap items-center gap-4 text-sm">
                            <a href="{{ $item->originalUrl() }}" target="_blank" rel="noopener noreferrer"
                                class="font-semibold underline underline-offset-2">{{ __('Open the original') }} ↗</a>
                        </div>
                    @endunless
                </div>
            @endif

            @include('items.partials.highlights')

            <footer class="reader-border mt-16 border-t pt-6 font-sans text-sm">
                <p class="reader-muted">
                    {{ __('Saved :date.', ['date' => \App\Support\DisplayDate::long($item->added_at)]) }}
                    @if ($item->hasNoPage())
                        {{ $item->isEmailArticle() ? __('Received by email.') : __('Uploaded by you.') }}
                    @else
                        <a href="{{ $item->originalUrl() }}" target="_blank" rel="noopener noreferrer" class="break-all underline underline-offset-2">{{ $item->originalUrl() }}</a>
                    @endif
                </p>

                <details class="mt-6" id="edit-details">
                    <summary class="reader-muted cursor-pointer">{{ __('Edit title, tags and lists') }}</summary>
                    <form method="post" action="{{ route('items.update', $item) }}" class="mt-4 space-y-3">
                        @csrf
                        @method('patch')
                        <input type="hidden" name="lists_submitted" value="1">
                        <div>
                            <label for="title" class="reader-muted block text-xs font-semibold uppercase tracking-wide">{{ __('Title') }}</label>
                            <input id="title" name="title" type="text" value="{{ $item->title }}"
                                class="mt-1 block w-full rounded-md border-slate-300 text-slate-900 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                        </div>
                        <div>
                            <label for="tags" class="reader-muted block text-xs font-semibold uppercase tracking-wide">{{ __('Tags (comma-separated)') }}</label>
                            <input id="tags" name="tags" type="text" data-shortcut-tags data-tag-input="{{ route('tags.suggest', [], false) }}" value="{{ $item->tags->pluck('name')->implode(', ') }}"
                                class="mt-1 block w-full rounded-md border-slate-300 text-slate-900 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                        </div>
                        <fieldset>
                            <legend class="reader-muted block text-xs font-semibold uppercase tracking-wide">{{ __('Lists') }}</legend>
                            <p class="reader-muted mt-1 text-sm">{{ __('Lists are named collections. A link can belong to more than one.') }}</p>
                            @if ($lists->isEmpty())
                                <p class="reader-muted mt-2 text-sm">{{ __('No lists yet.') }}</p>
                            @else
                                <div class="mt-2 flex flex-wrap gap-x-5 gap-y-2">
                                    @foreach ($lists as $readingList)
                                        <label class="flex items-center gap-2 text-sm">
                                            <input type="checkbox" name="lists[]" value="{{ $readingList->id }}" @checked($item->readingLists->contains('id', $readingList->id)) class="rounded border-slate-300 focus:ring-teal-500">
                                            {{ $readingList->name }}
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                            <button type="button" data-dialog-open="create-item-list-dialog" class="reader-muted mt-3 text-sm underline underline-offset-2">{{ __('Create a list') }}</button>
                        </fieldset>
                        <x-primary-button>{{ __('Save') }}</x-primary-button>
                    </form>

                    <form method="post" action="{{ route('items.destroy', $item) }}" class="mt-6" data-shortcut="delete">
                        @csrf
                        @method('delete')
                        <button type="submit" class="text-red-700 underline underline-offset-2">{{ __('Delete this item') }}</button>
                    </form>
                </details>
            </footer>
        </article>
    </main>
        </div>
    </div>
    <dialog id="create-item-list-dialog" class="docket-dialog" aria-labelledby="create-item-list-title" @if ($errors->has('name')) data-open-on-load @endif>
        <form method="post" action="{{ route('lists.store') }}">
            @csrf
            <input type="hidden" name="item_id" value="{{ $item->id }}">
            <h2 id="create-item-list-title" class="text-lg font-semibold text-slate-900">{{ __('Create a list') }}</h2>
            <p class="mt-2 text-sm text-slate-600">{{ __('This link will be added to the new list.') }}</p>
            <label for="item-list-name" class="mt-4 block text-sm font-medium text-slate-700">{{ __('List name') }}</label>
            <input id="item-list-name" name="name" type="text" maxlength="100" required autofocus value="{{ old('name') }}" placeholder="{{ __('For example, WordPress') }}" class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
            <div class="mt-6 flex justify-end gap-3">
                <button type="button" data-dialog-close class="rounded-md border border-slate-300 px-4 py-2 text-sm">{{ __('Cancel') }}</button>
                <x-primary-button>{{ __('Create list') }}</x-primary-button>
            </div>
        </form>
    </dialog>
    @include('partials.quick-add')
    @include('partials.shortcuts')
    <x-scroll-to-top />
</body>

</html>
