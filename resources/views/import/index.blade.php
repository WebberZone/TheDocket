@php
    $running = ($import['state'] ?? null) === 'running';
    $building = ($export['state'] ?? null) === 'running';
    // Literal class names, so Tailwind finds them.
    $apps = [
        'pocket' => ['name' => 'Pocket', 'icon' => 'bookmark-square', 'accept' => '.zip,.csv,application/zip,text/csv', 'show' => 'group-has-[#from-pocket:checked]/from:block',
            'steps' => [__('Pocket has closed, so you need an export you already have.'), __('Choose the zip as it downloaded, or a CSV from inside it, and select Import.')],
            'gets' => __('Links, titles, tags, saved dates, and what was archived.'), 'loses' => __('Highlights and article text. Pages are fetched again.')],
        'instapaper' => ['name' => 'Instapaper', 'icon' => 'document-text', 'accept' => '.csv,text/csv', 'show' => 'group-has-[#from-instapaper:checked]/from:block', 'url' => 'https://www.instapaper.com/user',
            'steps' => [__('Sign in to Instapaper and open its settings page.'), __('Use the export option there to download your links as a CSV file.'), __('Choose that file here, then check which column is which.')],
            'gets' => __('Links, titles, tags, saved dates, folders as lists, archived links, and starred links as favorites.'), 'loses' => __('Highlights and article text.')],
        'reader' => ['name' => 'Readwise Reader', 'icon' => 'book-open', 'accept' => '.csv,text/csv', 'show' => 'group-has-[#from-reader:checked]/from:block', 'url' => 'https://docs.readwise.io/reader/docs/faqs/exporting',
            'steps' => [__('Open your Account profile at read.readwise.io/profile.'), __('Under Export account data, choose Export Library as CSV.'), __('Choose that file here, then check which column is which.')],
            'gets' => __('Links, titles, tags, saved dates and archived links. Shortlist and Feed become lists.'), 'loses' => __('Highlights, notes, reading progress, article text, and entries that came by email.')],
        'raindrop' => ['name' => 'Raindrop', 'icon' => 'squares-2x2', 'accept' => '.html,.htm,text/html', 'show' => 'group-has-[#from-raindrop:checked]/from:block', 'url' => 'https://help.raindrop.io/export',
            'steps' => [__('In Raindrop on the web or desktop, open the collection to export, or All bookmarks.'), __('Choose Export, then HTML.'), __('Choose that file here.')],
            'gets' => __('Links, titles, tags, saved dates, and folders as lists.'), 'loses' => __('Highlights, notes and uploaded files.')],
        'omnivore' => ['name' => 'Omnivore', 'icon' => 'newspaper', 'accept' => '.zip,.json,application/zip,application/json', 'show' => 'group-has-[#from-omnivore:checked]/from:block',
            'steps' => [__('Omnivore has closed, so you need an export you already have.'), __('Choose the export zip as it downloaded, and select Import.')],
            'gets' => __('Links, titles, labels, saved dates, archived links, reading progress and highlights.'), 'loses' => __('Article text. Pages are fetched again.')],
        'wallabag' => ['name' => 'wallabag', 'icon' => 'archive-box', 'accept' => '.json,application/json', 'show' => 'group-has-[#from-wallabag:checked]/from:block', 'url' => 'https://doc.wallabag.org/user/import/wallabagv2',
            'steps' => [__('In wallabag, open All articles.'), __('Export them as JSON.'), __('Choose that file here.')],
            'gets' => __('Links, titles, tags, saved dates, archived and starred links.'), 'loses' => __('Annotations and article text. Pages are fetched again.')],
        'karakeep' => ['name' => 'Karakeep', 'icon' => 'tag', 'accept' => '.json,.html,.htm,application/json,text/html', 'show' => 'group-has-[#from-karakeep:checked]/from:block',
            'steps' => [__('In Karakeep, open Settings, then Import / export.'), __('Set the export format to JSON (Karakeep format) and choose Export bookmarks.'), __('Choose that file here.')],
            'gets' => __('Links, titles, tags, saved dates, archived links, notes on bookmarks, and lists (a list inside another becomes Parent/Child).'), 'loses' => __('Text notes, files and smart lists.')],
        'linkwarden' => ['name' => 'Linkwarden', 'icon' => 'share', 'accept' => '.json,.html,.htm,application/json,text/html', 'show' => 'group-has-[#from-linkwarden:checked]/from:block',
            'steps' => [__('In Linkwarden, open Settings, then Account.'), __('Under Download data, choose Export Data.'), __('Choose that JSON file here.')],
            'gets' => __('Links, names, tags, saved dates, descriptions as notes, collections as lists (Parent/Child), and pinned links as favorites.'), 'loses' => __('Saved copies, uploaded files and highlights.')],
        'browser' => ['name' => 'Browser bookmarks', 'icon' => 'star', 'accept' => '.html,.htm,text/html', 'show' => 'group-has-[#from-browser:checked]/from:block', 'url' => 'https://support.google.com/chrome/answer/96816',
            'steps' => [__('Open your browser’s bookmark manager. In Chrome it is under the three-dot menu, Bookmarks and lists.'), __('Choose to export the bookmarks as an HTML file.'), __('Choose that file here.')],
            'gets' => __('Links, titles, dates added, and folders as lists.'), 'loses' => __('Icons and anything that is not a web address.')],
        'csv' => ['name' => 'Other CSV', 'icon' => 'list-bullet', 'accept' => '.csv,text/csv', 'show' => 'group-has-[#from-csv:checked]/from:block',
            'steps' => [__('Export your links as a CSV file with a header row and a column of web addresses.'), __('Choose that file here, then say which column is which.')],
            'gets' => __('Links, and any titles, tags, folders, dates, archived, favorite and note columns you point to.'), 'loses' => __('Everything else.')],
    ];
    $file = 'mt-1 block w-full text-sm text-slate-700 file:mr-4 file:rounded-md file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200';
    $button = 'inline-flex items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50';
    $sizeCheck = fn (?int $kb): string => $kb === null ? '' : 'data-max-bytes="'.($kb * 1024).'" data-too-large="'.e(__('That file is larger than :size.', ['size' => \App\Support\Uploads::format($kb)])).'"';
@endphp
<x-app-layout>
    @if ($running || $building)
        {{-- Without JavaScript, reloading shows progress and, with no queue worker, carries the work on. --}}
        @push('head')
            <noscript><meta http-equiv="refresh" content="15"></noscript>
        @endpush
    @endif

    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::ImportExport" :title="__('Import & export')" :description="__('Your library in and out. Restoring and importing only add; nothing is overwritten.')" />
    </x-slot>

    <div class="py-8" @if ($running || $building) data-progress-poll @endif>
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-input-error :messages="$errors->get('export')" />
            @if (request()->boolean('too_large'))
                <p class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ \App\Http\Controllers\ImportController::tooLargeMessage() }}</p>
            @endif

            @if ($import)
                <div data-progress="import" class="rounded-md border p-3 text-sm {{ $import['state'] === 'failed' ? 'border-red-200 bg-red-50 text-red-800' : 'border-slate-200 bg-slate-50 text-slate-700' }}" role="status">
                    @if ($running)
                        <p class="font-medium">{{ __('Import in progress.') }}</p>
                        <p>{{ __('So far: :summary', ['summary' => $importSummary]) }}
                        @if ($importNeedsPage)
                            {{ __('This server has no queue worker, so leave it open until it finishes.') }}
                        @endif</p>
                    @elseif ($import['state'] === 'failed')
                        <p class="font-medium">{{ $import['message'] }}</p>
                        <p>{{ __('Before it stopped: :summary', ['summary' => $importSummary]) }}</p>
                    @else
                        <p class="font-medium">{{ __('Last import finished :when.', ['when' => \Illuminate\Support\Carbon::parse($import['updated_at'])->diffForHumans()]) }}</p>
                        <p>{{ $importSummary }}</p>
                    @endif
                </div>
            @endif

            @if ($syncQueue && ! config('docket.hosted') && auth()->user()->can('manage-server'))
                <p class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{{ __('Fetching is deferred: articles wait for a queue worker. Set QUEUE_CONNECTION=database and set up the cron line.') }}</p>
            @endif
            @unless ($schedulerHealthy || config('docket.hosted') || ! auth()->user()->can('manage-server'))
                <p class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{{ __('Heads up: background tasks are not running, so imported articles will not be fetched. Check Admin settings, Server.') }}</p>
            @endunless

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Your :app') }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ trans_choice('Your library has :count item.|Your library has :count items.', $itemCount) }}</p>

                <div class="mt-5 grid gap-6 lg:grid-cols-2">
                    <div data-progress="export">
                        <h3 class="font-medium text-slate-900">{{ __('Export') }}</h3>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <a href="{{ route('export.links') }}" class="{{ $button }}"><x-icon name="list-bullet" />{{ __('Links only') }}</a>
                            <form method="post" action="{{ route('export.start') }}">
                                @csrf
                                <button type="submit" class="{{ $button }}" @disabled($building)><x-icon name="archive-box" />{{ __('Full library') }}</button>
                            </form>
                        </div>
                        <p class="mt-2 text-sm text-slate-500">{{ __('Exports hold no files: no images, screenshots, page copies or PDFs. Links only also leaves out article text, highlights, notes, emails and uploaded PDFs.') }}
                            <x-guide-link :slug="\App\Support\Guide::PAGES['import']" /></p>
                        @if ($building)
                            <p class="mt-3 text-sm font-medium text-slate-700" role="status">{{ $exportProgress }}</p>
                            @if ($exportNeedsPage)
                                <p class="text-sm text-slate-600">{{ __('Keep this page open until it finishes.') }}</p>
                            @endif
                        @elseif ($exportReady)
                            <p class="mt-3 text-sm"><a href="{{ route('export.download') }}" class="font-medium text-teal-800 underline">{{ __('Download your export (:size MB)', ['size' => number_format($export['size'] / 1048576, 1)]) }}</a></p>
                            @if ($export['message'] ?? null)
                                <p class="mt-2 text-sm text-amber-800" role="status">{{ $export['message'] }}</p>
                            @endif
                        @elseif (($export['state'] ?? null) === 'failed')
                            <p class="mt-3 text-sm text-red-700" role="status">{{ $export['message'] }}</p>
                        @endif

                        @if ($automatic !== null)
                            <h3 class="mt-6 font-medium text-slate-900">{{ __('Automatic exports') }}</h3>
                            <p class="mt-1 text-sm text-slate-500">{{ __('A full library export is made every week. The last four are kept here.') }}</p>
                            @if ($automatic['kept'] === [] && $automatic['message'] === null)
                                <p class="mt-2 text-sm text-slate-600">{{ $automatic['waiting'] ? __('These need the scheduler, which is not running.') : __('The first appears here within a day.') }}</p>
                            @endif
                            @if ($automatic['message'] !== null)
                                <p class="mt-2 text-sm text-red-700">{{ $automatic['message'] }}</p>
                            @endif
                            <ul class="mt-2 divide-y divide-slate-200 text-sm">
                                @foreach ($automatic['kept'] as $kept)
                                    <li class="flex items-center justify-between gap-4 py-2">
                                        <a href="{{ route('export.automatic', $kept['date']) }}" class="font-medium text-teal-800 underline">{{ \App\Support\DisplayDate::long(\Illuminate\Support\Carbon::parse($kept['date'])) }}</a>
                                        <span class="ml-auto text-slate-500">{{ __(':size MB', ['size' => number_format($kept['size'] / 1048576, 1)]) }}</span>
                                        <form method="post" action="{{ route('export.automatic.destroy', $kept['date']) }}" data-confirm="{{ __('Delete this export? Your library stays as it is.') }}">
                                            @csrf
                                            @method('delete')
                                            <button type="submit" class="text-slate-500 hover:text-red-700">{{ __('Delete') }}</button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div>
                        <h3 class="font-medium text-slate-900">{{ __('Restore') }}</h3>
                        <form method="post" action="{{ route('import.store') }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                            @csrf
                            <div>
                                <label for="backup" class="block text-sm font-medium text-slate-700">{{ __(':app export (zip)') }}</label>
                                <input id="backup" name="file" type="file" accept=".zip,.json,application/zip,application/json" required class="{{ $file }}" {!! $sizeCheck($maxLargeKb) !!}>
                            </div>
                            <x-primary-button>{{ __('Restore') }}</x-primary-button>
                        </form>
                        <p class="mt-2 text-sm text-slate-500">{{ __(':app works out whether the zip is a full library or links only.') }}
                            @if ($maxLargeKb !== null)
                                {{ config('docket.hosted')
                                    ? __('Up to :size here. For a bigger one, contact support.', ['size' => \App\Support\Uploads::format($maxLargeKb)])
                                    : __('This server accepts up to :size. For a bigger one, raise PHP’s upload limits, or use php artisan docket:export and docket:import.', ['size' => \App\Support\Uploads::format($maxLargeKb)]) }}
                            @endif
                        </p>
                    </div>
                </div>
                <x-input-error class="mt-3" :messages="$errors->get('file')" />
            </section>

            <section class="group/from rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Bring links from another app') }}</h2>
                <fieldset class="mt-4">
                    <legend class="sr-only">{{ __('App to import from') }}</legend>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                        @foreach ($apps as $key => $app)
                            <label class="flex cursor-pointer items-center gap-2 rounded-md border border-slate-200 p-3 text-sm font-medium text-slate-800 hover:bg-slate-50 has-checked:border-teal-600 has-checked:bg-teal-50 has-focus-visible:outline has-focus-visible:outline-2 has-focus-visible:outline-teal-700">
                                <input type="radio" name="from" id="from-{{ $key }}" class="sr-only">
                                <x-icon :name="$app['icon']" class="h-5 w-5 shrink-0 text-slate-500" />{{ __($app['name']) }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                @foreach ($apps as $key => $app)
                    @php($limit = in_array($key, ['pocket', 'instapaper', 'reader', 'csv'], true) ? $maxKb : $maxLargeKb)
                    <div class="mt-5 hidden space-y-4 text-sm {{ $app['show'] }}">
                        <ol class="list-decimal space-y-1 pl-5 text-slate-700">
                            @foreach ($app['steps'] as $step)
                                <li>{{ $step }}</li>
                            @endforeach
                        </ol>
                        @isset($app['url'])
                            <p><a href="{{ $app['url'] }}" target="_blank" rel="noopener noreferrer" class="text-teal-800 underline underline-offset-2">{{ __(':name export page', ['name' => __($app['name'])]) }}</a></p>
                        @endisset
                        <dl class="grid gap-3 text-slate-600 sm:grid-cols-2">
                            <div><dt class="font-medium text-slate-900">{{ __('Comes across') }}</dt><dd>{{ $app['gets'] }}</dd></div>
                            <div><dt class="font-medium text-slate-900">{{ __('Left behind') }}</dt><dd>{{ $app['loses'] }}</dd></div>
                        </dl>
                        <form method="post" action="{{ route('import.store') }}" enctype="multipart/form-data" class="space-y-3">
                            @csrf
                            <div>
                                <label for="file-{{ $key }}" class="block text-sm font-medium text-slate-700">{{ __('Export file') }}</label>
                                <input id="file-{{ $key }}" name="file" type="file" accept="{{ $app['accept'] }}" required class="{{ $file }}" {!! $sizeCheck($limit) !!}>
                                @if ($limit !== null)
                                    <p class="mt-1 text-xs text-slate-500">{{ __('Up to :size.', ['size' => \App\Support\Uploads::format($limit)]) }}</p>
                                @endif
                            </div>
                            <x-primary-button>{{ __('Import') }}</x-primary-button>
                        </form>
                    </div>
                @endforeach
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Other formats') }}</h2>
                <div class="mt-4 flex flex-wrap gap-3">
                    <a href="{{ route('export.csv') }}" class="{{ $button }}"><x-icon name="arrow-down-tray" />{{ __('CSV') }}</a>
                    <a href="{{ route('export.csv', ['for' => 'spreadsheet']) }}" class="{{ $button }}"><x-icon name="arrow-down-tray" />{{ __('Spreadsheet CSV') }}</a>
                    <a href="{{ route('export.highlights') }}" class="{{ $button }}"><x-icon name="arrow-down-tray" />{{ app(\App\Services\Features::class)->enabled(\App\Enums\Feature::Notes) ? __('Highlights and notes (Markdown)') : __('Highlights (Markdown)') }}</a>
                    @if ($feedsOn)
                        <a href="{{ route('feeds.export') }}" class="{{ $button }}"><x-icon name="rss" />{{ __('Feeds (OPML)') }}</a>
                    @endif
                </div>
                @if ($feedsOn)
                    <form method="post" action="{{ route('feeds.import') }}" enctype="multipart/form-data" class="mt-5 flex flex-wrap items-end gap-3">
                        @csrf
                        <div>
                            <label for="opml" class="block text-sm font-medium text-slate-700">{{ __('Import an OPML file') }}</label>
                            <input id="opml" name="opml" type="file" accept=".opml,.xml,text/xml,text/x-opml" required class="{{ $file }}">
                        </div>
                        <x-primary-button>{{ __('Import') }}</x-primary-button>
                        <x-input-error :messages="$errors->get('opml')" />
                    </form>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
