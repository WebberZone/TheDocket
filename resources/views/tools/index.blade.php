<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Tools" :title="__('Tools')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            {{-- Output from the last tool run, flashed by ToolsController::run() --}}
            @if (session('tool_ran'))
                <div class="p-4 sm:p-6 bg-white shadow sm:rounded-lg">
                    <div class="flex items-center gap-2">
                        <h3 class="text-lg font-medium text-slate-900">
                            {{ session('tool_ran') }}
                        </h3>
                        @if (session('tool_exit_code') === 0)
                            <span
                                class="text-xs font-semibold uppercase tracking-wide text-green-700 bg-green-100 rounded px-2 py-0.5">{{ __('Success') }}</span>
                        @else
                            <span
                                class="text-xs font-semibold uppercase tracking-wide text-red-700 bg-red-100 rounded px-2 py-0.5">{{ __('Failed (exit :code)', ['code' => session('tool_exit_code')]) }}</span>
                        @endif
                    </div>
                    <pre
                        class="mt-3 p-4 bg-slate-900 text-white font-mono text-sm rounded overflow-x-auto whitespace-pre-wrap border border-slate-800">{{ session('tool_output') }}</pre>
                </div>
            @endif

            @if ($errors->any())
                <div role="alert" class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900">
                    <p class="font-semibold">{{ __('The requested action was not completed.') }}</p>
                    <ul class="mt-2 list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @unless (is_array($releaseUpdate))
                <x-update-notice />
            @endunless

            @if (! config('docket.hosted') && auth()->user()->can('install-updates'))
            <section aria-labelledby="updates-heading" class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-3xl">
                    <h2 id="updates-heading" class="text-lg font-medium text-slate-900">{{ __('Docket updates') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('Check GitHub for a stable release and install it without replacing your links, account, settings or stored images. Back up Docket before updating.') }}</p>

                    @if ($updaterSupported || $addonUpdates || is_dir(base_path('addons')))
                        <form method="post" action="{{ route('tools.updates.check', [], false) }}" class="mt-4">
                            @csrf
                            <x-secondary-button type="submit">{{ __('Check for updates') }}</x-secondary-button>
                        </form>
                    @endif
                    @unless ($updaterSupported)
                        <p class="mt-3 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{{ __('The in-app updater supports writable release ZIP installations only. Git checkouts and read-only hosts must use the manual update steps.') }}</p>
                    @endunless

                    @if (session('release_update_error'))
                        <p class="mt-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-900" role="alert">{{ session('release_update_error') }}</p>
                    @endif

                    @if (is_array($releaseUpdate))
                        <div class="mt-4 rounded-md border border-slate-200 p-4">
                            @if ($releaseUpdate['available'])
                                <h3 class="font-medium text-slate-900">{{ __('Docket :version is available', ['version' => $releaseUpdate['latest']]) }}</h3>
                                <dl class="mt-3 grid gap-2 text-sm text-slate-700">
                                    <div class="flex flex-wrap gap-x-2">
                                        <dt class="font-medium text-slate-900">{{ __('Installed version') }}</dt>
                                        <dd>{{ $releaseUpdate['current'] }}</dd>
                                    </div>
                                    <div class="flex flex-wrap gap-x-2">
                                        <dt class="font-medium text-slate-900">{{ __('Latest available version') }}</dt>
                                        <dd>{{ $releaseUpdate['latest'] }}</dd>
                                    </div>
                                    <div class="flex flex-wrap gap-x-2">
                                        <dt class="font-medium text-slate-900">{{ __('Download size') }}</dt>
                                        <dd>{{ __(':size MB', ['size' => number_format($releaseUpdate['download_size'] / 1_000_000, 1)]) }}</dd>
                                    </div>
                                </dl>
                                <div class="mt-4 flex flex-wrap items-center gap-3">
                                    <x-secondary-button
                                        type="button"
                                        data-dialog-open="release-details-dialog"
                                        data-release-details-open
                                        aria-haspopup="dialog"
                                        aria-controls="release-details-dialog"
                                    >{{ __('View update details') }}</x-secondary-button>
                                    <form method="post" action="{{ route('tools.updates.install', [], false) }}" data-release-install>
                                        @csrf
                                        <input type="hidden" name="version" value="{{ $releaseUpdate['latest'] }}">
                                        <x-primary-button>{{ __('Install update') }}</x-primary-button>
                                    </form>
                                </div>
                            @else
                                @if ($releaseUpdate['current_is_newer'])
                                    <p class="text-sm text-slate-700" role="status">{{ __('You are running Docket :current, which is newer than the latest stable release (:latest).', ['current' => $releaseUpdate['current'], 'latest' => $releaseUpdate['latest']]) }}</p>
                                @else
                                    <p class="text-sm text-slate-700" role="status">{{ __('Docket :version is up to date.', ['version' => $releaseUpdate['current']]) }}</p>
                                @endif
                            @endif
                        </div>

                        @if ($releaseUpdate['available'])
                            <dialog
                                id="release-details-dialog"
                                class="docket-dialog docket-release-dialog"
                                aria-labelledby="release-details-title"
                                aria-describedby="release-details-summary"
                                aria-modal="true"
                                data-release-history-url="{{ route('tools.updates.history', [], false) }}"
                                data-installed-version="{{ $releaseUpdate['current'] }}"
                            >
                                <div class="docket-release-panel">
                                <header class="flex shrink-0 items-start justify-between gap-3 border-b border-slate-200 px-4 py-4 sm:px-6">
                                    <div class="min-w-0">
                                        <h2 id="release-details-title" class="text-lg font-semibold text-slate-900">{{ __('Docket update details') }}</h2>
                                        <p id="release-details-summary" class="mt-1 text-sm text-slate-600">
                                            <span class="sr-only">{{ __('Installed version') }}</span>
                                            {{ $releaseUpdate['current'] }}
                                            <span aria-hidden="true">→</span>
                                            <span class="sr-only">{{ __('Latest available version') }}</span>
                                            {{ $releaseUpdate['latest'] }}
                                        </p>
                                    </div>
                                    <button type="button" data-dialog-close autofocus aria-label="{{ __('Close') }}" class="shrink-0 rounded-md p-2 text-slate-600 hover:bg-slate-100 hover:text-slate-900">
                                        <span aria-hidden="true" class="block text-xl leading-none">×</span>
                                    </button>
                                </header>
                                <div class="min-h-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-contain px-4 py-4 sm:px-6" tabindex="0" aria-label="{{ __('Release notes') }}">
                                    <p class="text-sm text-slate-600">{{ __('The updater checks the release checksum, backs up the application and SQLite database, and restores both if a step fails.') }}</p>
                                    <h3 class="mt-4 text-base font-semibold text-slate-900">{{ __('What\'s new since :version', ['version' => $releaseUpdate['current']]) }}</h3>
                                    <div data-release-details-controls hidden class="mt-3 gap-2">
                                        <button type="button" data-release-expand-all class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ __('Expand all') }}</button>
                                        <button type="button" data-release-collapse-all class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ __('Collapse all') }}</button>
                                    </div>
                                    <p data-release-details-status class="sr-only" role="status"></p>
                                    <div data-release-details-results class="mt-3 min-w-0">
                                        <p data-release-details-loading role="status" class="text-sm text-slate-600">{{ __('Loading release notes…') }}</p>
                                    </div>
                                    <p data-release-details-incomplete hidden class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950" role="status">{{ __('Older release notes in this range could not all be loaded.') }}</p>
                                    <p class="mt-4 text-sm">
                                        <a href="https://github.com/WebberZone/TheDocket/releases" target="_blank" rel="noopener noreferrer">{{ __('View the full release history on GitHub') }}</a>
                                    </p>
                                </div>
                                <footer class="flex shrink-0 flex-col-reverse gap-2 border-t border-slate-200 px-4 py-4 sm:flex-row sm:justify-end sm:px-6">
                                    <x-secondary-button type="button" data-dialog-close class="w-full sm:w-auto">{{ __('Close') }}</x-secondary-button>
                                    <form method="post" action="{{ route('tools.updates.install', [], false) }}" data-release-install class="w-full sm:w-auto">
                                        @csrf
                                        <input type="hidden" name="version" value="{{ $releaseUpdate['latest'] }}">
                                        <x-primary-button class="w-full sm:w-auto">{{ __('Install update') }}</x-primary-button>
                                    </form>
                                </footer>
                                <template id="release-details-fallback">
                                    <section class="border-b border-slate-200 py-3">
                                        <h4 class="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm font-semibold text-slate-900">
                                            {{ $releaseUpdate['latest'] }}
                                            <span class="rounded bg-teal-100 px-2 py-0.5 text-xs font-semibold uppercase tracking-wide text-teal-800">{{ __('Latest') }}</span>
                                        </h4>
                                        <div class="release-notes mt-3 text-sm text-slate-600">
                                            @if (filled($releaseUpdate['notes'] ?? null))
                                                {!! \Illuminate\Support\Str::markdown($releaseUpdate['notes'], ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
                                            @else
                                                <p>{{ __('This release has no notes.') }}</p>
                                            @endif
                                        </div>
                                    </section>
                                </template>
                                </div>
                            </dialog>
                        @endif
                    @endif
                </div>
            </section>
            @endif

            @if ($addonUpdates || session('addon_check_errors'))
                <section aria-labelledby="addon-updates-heading" class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <h2 id="addon-updates-heading" class="text-lg font-medium text-slate-900">{{ __('Add-on updates') }}</h2>
                    @foreach (session('addon_check_errors', []) as $id)
                        <p class="mt-2 text-sm text-red-800">{{ __('Could not check :id for updates.', ['id' => $id]) }}</p>
                    @endforeach
                    @foreach ($addonUpdates as $id => ['name' => $name, 'update' => $update])
                        <article class="mt-4">
                            <h3 class="break-words font-medium text-slate-900">{{ $name }}</h3>
                            @include('addons.update', ['id' => $id, 'update' => $update, 'paused' => $addonsPaused])
                        </article>
                    @endforeach
                </section>
            @endif

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <header>
                    <h2 class="text-lg font-medium text-slate-900">
                        {{ __('Maintenance tools') }}
                    </h2>

                    <p class="mt-1 text-sm text-slate-600">
                        {{ config('docket.hosted')
                            ? __('Each button runs one task and shows its result above.')
                            : __('Each button runs one artisan command on the server and shows its output above. Everything here is also available from the command line, e.g. php artisan docket:refetch.') }}
                    </p>
                </header>

                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    @foreach ($tools as $key => $tool)
                        <div class="border border-slate-200 rounded-lg p-4 flex flex-col">
                            <h3 class="font-medium text-slate-900">{{ __($tool['label']) }}</h3>
                            <p class="mt-1 text-sm text-slate-600 flex-1">{{ __($tool['description']) }}</p>
                            <form method="post" action="{{ route('tools.run', $key, false) }}" class="mt-3">
                                @csrf
                                <x-secondary-button type="submit">{{ __('Run') }}</x-secondary-button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>


            <section aria-labelledby="reset-heading" class="rounded-lg border-2 border-red-300 bg-red-50 p-4 shadow sm:p-8">
                <h2 id="reset-heading" class="text-lg font-semibold text-red-950">{{ __('Danger zone: reset :app') }}</h2>
                <p class="mt-2 max-w-3xl text-sm text-red-900">{{ __('These actions permanently delete data. They require your current password and a typed confirmation phrase. There is no undo.') }}</p>

                <div class="mt-6 grid gap-5 lg:grid-cols-2">
                    <div class="rounded-lg border border-red-200 bg-white p-4 sm:p-6">
                        <h3 class="font-semibold text-slate-950">{{ __('Reset content') }}</h3>
                        <p class="mt-2 text-sm text-slate-700">{{ __('Delete every saved link, extracted article, image, tag and list, clear queued work, and restart link numbering at 1. Keep your owner account, settings, API tokens and installation.') }}</p>
                        <form method="post" action="{{ route('tools.reset', ['mode' => 'content'], false) }}" class="mt-4 space-y-3">
                            @csrf
                            <div>
                                <label for="content-reset-password" class="block text-sm font-medium text-slate-700">{{ __('Current password') }}</label>
                                <input id="content-reset-password" name="password" type="password" autocomplete="current-password" required class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-red-500 focus:ring-red-500">
                            </div>
                            <div>
                                <label for="content-reset-confirmation" class="block text-sm font-medium text-slate-700">{{ __('Type RESET CONTENT to confirm') }}</label>
                                <input id="content-reset-confirmation" name="confirmation" type="text" autocomplete="off" required class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-red-500 focus:ring-red-500">
                            </div>
                            <button type="submit" class="cursor-pointer rounded-md bg-red-800 px-4 py-2 text-sm font-semibold text-white hover:bg-red-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-800">{{ __('Reset content') }}</button>
                        </form>
                    </div>

                    @if (! config('docket.hosted') && auth()->user()->can('manage-server'))
                    <div class="rounded-lg border border-red-300 bg-white p-4 sm:p-6">
                        <h3 class="font-semibold text-red-950">{{ __('Reset installation') }}</h3>
                        <p class="mt-2 text-sm text-slate-700">{{ __('Delete all saved content, the owner account, settings, API tokens and queued work. Keep the app files, database schema, .env configuration and application key, then return to the browser installer. Only this browser can use the installer until setup is complete. Off-site backups and offline copies on other devices are not deleted.') }}</p>
                        <form method="post" action="{{ route('tools.reset', ['mode' => 'installation'], false) }}" class="mt-4 space-y-3">
                            @csrf
                            <div>
                                <label for="installation-reset-password" class="block text-sm font-medium text-slate-700">{{ __('Current password') }}</label>
                                <input id="installation-reset-password" name="password" type="password" autocomplete="current-password" required class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-red-500 focus:ring-red-500">
                            </div>
                            <div>
                                <label for="installation-reset-confirmation" class="block text-sm font-medium text-slate-700">{{ __('Type RESET INSTALLATION to confirm') }}</label>
                                <input id="installation-reset-confirmation" name="confirmation" type="text" autocomplete="off" required class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-red-500 focus:ring-red-500">
                            </div>
                            <button type="submit" class="cursor-pointer rounded-md bg-red-950 px-4 py-2 text-sm font-semibold text-white hover:bg-black focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-800">{{ __('Reset installation') }}</button>
                        </form>
                    </div>
                    @endif
                </div>
            </section>

        </div>
    </div>
</x-app-layout>
