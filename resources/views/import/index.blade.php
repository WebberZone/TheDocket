<x-app-layout>
    @if (($import['state'] ?? null) === 'running')
        {{-- Shows progress and, with no queue worker, carries the import on. --}}
        @push('head')
            <meta http-equiv="refresh" content="15">
        @endpush
    @endif

    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::ImportExport" :title="__('Import & export')" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Import') }}</h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ __('Upload the zip from Pocket\'s export as it downloaded, or a CSV from inside it (columns: title, url, time_added, tags, status). Every CSV in the zip is imported; the annotations are not. Each link keeps its saved date, tags and Inbox or archived status. Importing the same file again is safe: links already here are skipped, apart from gaining any tags they were missing.') }}
                </p>
                <p class="mt-2 text-sm text-slate-600">
                    {{ __('To move from another Docket, upload its JSON export. Tags, lists, highlights and notes, favourites, Inbox or archived status, reading position and saved dates come with it. Links already here, including any in the Trash, only gain missing tags, lists and highlights. Articles are fetched again rather than copied.') }}
                </p>
                <p class="mt-2 text-sm text-slate-600">
                    {{ __('From a browser, Raindrop, Linkwarden or Karakeep, upload the bookmarks HTML file; folders become lists. From Instapaper, Readwise Reader or anything else, upload its CSV and choose which columns to use.') }}
                </p>
                <p class="mt-2 text-sm text-slate-600">
                    {{ __('Upload wallabag\'s JSON export or Omnivore\'s export zip as they downloaded. Tags, Inbox or archived status and saved dates are kept, wallabag\'s starred links become favourites, and Omnivore\'s highlights and notes come too.') }}
                </p>
                <p class="mt-2 text-sm text-slate-600">
                    {{ __('Articles are fetched in the background, one every :seconds seconds, so a big import takes a while to fill in.', ['seconds' => settings('import.spacing_seconds')]) }}
                </p>
                @if ($syncQueue && ! config('docket.hosted'))
                    <div class="mt-3 rounded-md border border-amber-200 bg-amber-50 p-3">
                        <p class="text-sm text-amber-800">
                            {{ __('Fetching is deferred: this server runs background jobs immediately (QUEUE_CONNECTION=sync), so imported articles are queued on the database queue rather than fetched during the import, and wait there until a queue worker runs. Set QUEUE_CONNECTION=database in .env and set up the cron line or cron URL from Settings; the queued fetches then run.') }}
                        </p>
                    </div>
                @endif
                @unless ($schedulerHealthy || config('docket.hosted'))
                    <div class="mt-3 rounded-md border border-amber-200 bg-amber-50 p-3">
                        <p class="text-sm text-amber-800">
                            {{ __('Heads up: background tasks are not running on this server, so imported articles will not be fetched. Set up the cron line or the cron URL on the Settings page first.') }}
                        </p>
                    </div>
                @endunless

                @if ($import)
                    <div class="mt-3 rounded-md border p-3 text-sm {{ $import['state'] === 'failed' ? 'border-red-200 bg-red-50 text-red-800' : 'border-slate-200 bg-slate-50 text-slate-700' }}" role="status">
                        @if ($import['state'] === 'running')
                            <p class="font-medium">{{ __('Import in progress.') }}</p>
                            <p>{{ __('So far: :summary', ['summary' => $importSummary]) }} {{ __('This page refreshes itself every 15 seconds.') }}
                            @if ($importNeedsPage)
                                {{ __('This server has no queue worker running, so the import moves on while this page is open: leave it open until it finishes. Closing it pauses the import; opening it again carries on.') }}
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

                <form method="post" action="{{ route('import.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4">
                    @csrf
                    <div>
                        <label for="file" class="block text-sm font-medium text-slate-700">{{ __('Export file') }}</label>
                        <input id="file" name="file" type="file" accept=".zip,.csv,.json,.html,.htm,application/zip,text/csv,application/json,text/html" required
                            class="mt-1 block w-full text-sm text-slate-700 file:mr-4 file:rounded-md file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200">
                        <p class="mt-1 text-xs text-slate-500">{{ __('CSV and Pocket files up to :size MB, JSON, HTML and Omnivore zips up to :large MB, subject to your server\'s upload limit. Command-line alternatives: php artisan docket:import-pocket or docket:import.', ['size' => round($maxKb / 1024), 'large' => round($maxLargeKb / 1024)]) }}</p>
                        <x-input-error class="mt-2" :messages="$errors->get('file')" />
                    </div>
                    <x-primary-button>{{ __('Import') }}</x-primary-button>
                </form>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Export') }}</h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ trans_choice('Your library has :count item.|Your library has :count items.', $itemCount) }}
                </p>
                <ul class="mt-4 space-y-3 text-sm">
                    <li>
                        <a href="{{ route('export.csv') }}" class="font-medium text-teal-800 hover:underline">{{ __('Download CSV') }}</a>
                        <span class="text-slate-600">— {{ __('the same columns as Pocket\'s export, so it imports back into Docket or anything that reads Pocket files.') }}</span>
                    </li>
                    <li>
                        <a href="{{ route('export.csv', ['for' => 'spreadsheet']) }}" class="font-medium text-teal-800 hover:underline">{{ __('Download CSV for spreadsheets') }}</a>
                        <span class="text-slate-600">— {{ __('the same columns, safe to open in Excel, Numbers or Sheets: any title or tag that starts like a formula is kept as plain text (with a leading apostrophe), so a hostile page title can\'t run as a formula. Use the plain CSV for importing.') }}</span>
                    </li>
                    <li>
                        <a href="{{ route('export.highlights') }}" class="font-medium text-teal-800 hover:underline">{{ __('Download highlights as Markdown') }}</a>
                        <span class="text-slate-600">— {{ __('every highlight and note in one file, for Obsidian or another notes app.') }}</span>
                    </li>
                    <li>
                        <a href="{{ route('export.json') }}" class="font-medium text-teal-800 hover:underline">{{ __('Download JSON') }}</a>
                        <span class="text-slate-600">— {{ __('everything, including the saved article text and HTML.') }}</span>
                    </li>
                </ul>
            </section>

            @if (app(\App\Services\Features::class)->enabled(\App\Enums\Feature::Epub) && app(\App\Services\Epub\Kindle::class)->available())
                <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-medium text-slate-900">{{ __('Send to Kindle') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('Articles, lists and tags can be emailed to your Kindle as books. In your Amazon account, add the address Docket sends from to the approved senders.') }}</p>
                    <form method="post" action="{{ route('kindle.update') }}" class="mt-4 flex flex-wrap items-end gap-3">
                        @csrf
                        @method('put')
                        <div>
                            <x-input-label for="kindle_email" :value="__('Your @kindle.com address')" />
                            <x-text-input id="kindle_email" name="kindle_email" type="email" class="mt-1 block w-72" :value="old('kindle_email', app(\App\Services\Epub\Kindle::class)->address())" />
                        </div>
                        <x-primary-button>{{ __('Save') }}</x-primary-button>
                    </form>
                    <x-input-error class="mt-2" :messages="$errors->get('kindle_email')" />
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
