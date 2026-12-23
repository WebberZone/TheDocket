@php
    $running = ($import['state'] ?? null) === 'running';
    $building = ($export['state'] ?? null) === 'running';
    // Literal class names, so Tailwind finds them.
    $apps = [
        'pocket' => ['Pocket', 'bookmark-square', 'The zip from its export, or a CSV from inside it.', 'group-has-[#from-pocket:checked]/from:block'],
        'instapaper' => ['Instapaper', 'document-text', 'Its CSV export. You choose the columns next.', 'group-has-[#from-instapaper:checked]/from:block'],
        'reader' => ['Readwise Reader', 'book-open', 'Its CSV export. You choose the columns next.', 'group-has-[#from-reader:checked]/from:block'],
        'raindrop' => ['Raindrop', 'squares-2x2', 'Its bookmarks HTML export. Folders become lists.', 'group-has-[#from-raindrop:checked]/from:block'],
        'omnivore' => ['Omnivore', 'newspaper', 'The export zip as it downloaded.', 'group-has-[#from-omnivore:checked]/from:block'],
        'wallabag' => ['wallabag', 'archive-box', 'Its JSON export.', 'group-has-[#from-wallabag:checked]/from:block'],
        'karakeep' => ['Karakeep', 'tag', 'Its bookmarks HTML export. Folders become lists.', 'group-has-[#from-karakeep:checked]/from:block'],
        'linkwarden' => ['Linkwarden', 'share', 'Its bookmarks HTML export. Folders become lists.', 'group-has-[#from-linkwarden:checked]/from:block'],
        'browser' => ['Browser bookmarks', 'star', 'The bookmarks HTML file your browser exports. Folders become lists.', 'group-has-[#from-browser:checked]/from:block'],
        'csv' => ['Other CSV', 'list-bullet', 'Any CSV with a column of links. You choose the columns next.', 'group-has-[#from-csv:checked]/from:block'],
    ];
    $file = 'mt-1 block w-full text-sm text-slate-700 file:mr-4 file:rounded-md file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200';
    $button = 'inline-flex items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50';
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

            @if ($syncQueue && ! config('docket.hosted'))
                <p class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{{ __('Fetching is deferred: articles wait for a queue worker. Set QUEUE_CONNECTION=database and set up the cron line.') }}</p>
            @endif
            @unless ($schedulerHealthy || config('docket.hosted'))
                <p class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{{ __('Heads up: background tasks are not running, so imported articles will not be fetched. Check Settings, Server.') }}</p>
            @endunless

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Your Docket') }}</h2>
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
                        <p class="mt-2 text-sm text-slate-500">{{ __('Both are zips of your links and settings. Full library adds article text, highlights, AI text and uploaded PDFs, and is kept for a day.') }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ config('docket.hosted')
                            ? __('Pictures, screenshots and page copies are left out.')
                            : __('Pictures, screenshots and page copies are left out. Off-site backups include them.') }}</p>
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
                    </div>

                    <div>
                        <h3 class="font-medium text-slate-900">{{ __('Restore') }}</h3>
                        <form method="post" action="{{ route('import.store') }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                            @csrf
                            <div>
                                <label for="backup" class="block text-sm font-medium text-slate-700">{{ __('Docket export (zip)') }}</label>
                                <input id="backup" name="file" type="file" accept=".zip,.json,application/zip,application/json" required class="{{ $file }}">
                            </div>
                            <x-primary-button>{{ __('Restore') }}</x-primary-button>
                        </form>
                        <p class="mt-2 text-sm text-slate-500">{{ config('docket.hosted')
                            ? __('Up to :size MB here. For a bigger one, contact support.', ['size' => round($maxLargeKb / 1024)])
                            : __('Up to :size MB here. For a bigger one, use php artisan docket:export and docket:import.', ['size' => round($maxLargeKb / 1024)]) }}</p>
                    </div>
                </div>
                <x-input-error class="mt-3" :messages="$errors->get('file')" />
            </section>

            <section class="group/from rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Bring links from another app') }}</h2>
                <fieldset class="mt-4">
                    <legend class="sr-only">{{ __('App to import from') }}</legend>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                        @foreach ($apps as $key => [$name, $icon])
                            <label class="flex cursor-pointer items-center gap-2 rounded-md border border-slate-200 p-3 text-sm font-medium text-slate-800 hover:bg-slate-50 has-checked:border-teal-600 has-checked:bg-teal-50 has-focus-visible:outline has-focus-visible:outline-2 has-focus-visible:outline-teal-700">
                                <input type="radio" name="from" id="from-{{ $key }}" class="sr-only">
                                <x-icon :name="$icon" class="h-5 w-5 shrink-0 text-slate-500" />{{ __($name) }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <form method="post" action="{{ route('import.store') }}" enctype="multipart/form-data" class="mt-4 hidden space-y-3 group-has-[input[name=from]:checked]/from:block">
                    @csrf
                    @foreach ($apps as [, , $hint, $show])
                        <p class="hidden text-sm text-slate-600 {{ $show }}">{{ __($hint) }}</p>
                    @endforeach
                    <div>
                        <label for="file" class="block text-sm font-medium text-slate-700">{{ __('Export file') }}</label>
                        <input id="file" name="file" type="file" accept=".zip,.csv,.json,.html,.htm,application/zip,text/csv,application/json,text/html" required class="{{ $file }}">
                        <p class="mt-1 text-xs text-slate-500">{{ __('CSV and Pocket files up to :size MB, others up to :large MB.', ['size' => round($maxKb / 1024), 'large' => round($maxLargeKb / 1024)]) }}</p>
                    </div>
                    <x-primary-button>{{ __('Import') }}</x-primary-button>
                </form>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Other formats') }}</h2>
                <div class="mt-4 flex flex-wrap gap-3">
                    <a href="{{ route('export.csv') }}" class="{{ $button }}"><x-icon name="arrow-down-tray" />{{ __('CSV') }}</a>
                    <a href="{{ route('export.csv', ['for' => 'spreadsheet']) }}" class="{{ $button }}"><x-icon name="arrow-down-tray" />{{ __('Spreadsheet CSV') }}</a>
                    <a href="{{ route('export.highlights') }}" class="{{ $button }}"><x-icon name="arrow-down-tray" />{{ __('Highlights (Markdown)') }}</a>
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
