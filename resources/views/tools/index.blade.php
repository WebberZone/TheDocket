<x-app-layout>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-slate-800 leading-tight">
            {{ __('Tools') }}
        </h1>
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

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <header>
                    <h2 class="text-lg font-medium text-slate-900">
                        {{ __('Maintenance tools') }}
                    </h2>

                    <p class="mt-1 text-sm text-slate-600">
                        {{ __('Each button runs one artisan command on the server and shows its output above. Everything here is also available from the command line, e.g. php artisan docket:refetch.') }}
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

            <section aria-labelledby="updates-heading" class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-3xl">
                    <h2 id="updates-heading" class="text-lg font-medium text-slate-900">{{ __('Docket updates') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('Check GitHub for a stable release and install it without replacing your links, account, settings or stored images. Back up Docket before updating.') }}</p>

                    @if ($updaterSupported)
                        <form method="post" action="{{ route('tools.updates.check', [], false) }}" class="mt-4">
                            @csrf
                            <x-secondary-button type="submit">{{ __('Check for updates') }}</x-secondary-button>
                        </form>
                    @else
                        <p class="mt-3 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{{ __('The in-app updater supports writable release ZIP installations only. Git checkouts and read-only hosts must use the manual update steps.') }}</p>
                    @endif

                    @if (session('release_update_error'))
                        <p class="mt-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-900" role="alert">{{ session('release_update_error') }}</p>
                    @endif

                    @if (is_array($releaseUpdate))
                        <div class="mt-4 rounded-md border border-slate-200 p-4">
                            @if ($releaseUpdate['available'])
                                <h3 class="font-medium text-slate-900">{{ __('Docket :version is available', ['version' => $releaseUpdate['latest']]) }}</h3>
                                <p class="mt-1 text-sm text-slate-600">{{ __('Installed version: :version. The download is :size MB. The updater verifies its SHA-256 checksum, backs up the application and SQLite database, then applies database migrations.', ['version' => $releaseUpdate['current'], 'size' => number_format($releaseUpdate['download_size'] / 1_000_000, 1)]) }}</p>
                                <p class="mt-2 text-sm text-slate-700">{{ __('The app will briefly enter maintenance mode. If an update step fails, Docket restores the previous code and database. Keep your separate backup as well.') }}</p>
                                <form method="post" action="{{ route('tools.updates.install', [], false) }}" class="mt-4 grid gap-3 sm:max-w-md">
                                    @csrf
                                    <input type="hidden" name="version" value="{{ $releaseUpdate['latest'] }}">
                                    <div>
                                        <label for="update-password" class="block text-sm font-medium text-slate-700">{{ __('Current password') }}</label>
                                        <input id="update-password" name="password" type="password" autocomplete="current-password" required class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-600 focus:ring-teal-600">
                                    </div>
                                    <div>
                                        <label for="update-confirmation" class="block text-sm font-medium text-slate-700">{{ __('Type UPDATE to confirm') }}</label>
                                        <input id="update-confirmation" name="confirmation" type="text" autocomplete="off" required class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-600 focus:ring-teal-600">
                                    </div>
                                    <button type="submit" class="w-fit cursor-pointer rounded-md bg-teal-800 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-800">{{ __('Install update') }}</button>
                                </form>
                                @if (filled($releaseUpdate['notes']))
                                    <details class="mt-4">
                                        <summary class="cursor-pointer text-sm font-medium text-slate-700">{{ __('Release notes') }}</summary>
                                        <pre class="mt-2 whitespace-pre-wrap text-sm text-slate-600">{{ $releaseUpdate['notes'] }}</pre>
                                    </details>
                                @endif
                            @else
                                @if ($releaseUpdate['current_is_newer'])
                                    <p class="text-sm text-slate-700" role="status">{{ __('You are running Docket :current, which is newer than the latest stable release (:latest).', ['current' => $releaseUpdate['current'], 'latest' => $releaseUpdate['latest']]) }}</p>
                                @else
                                    <p class="text-sm text-slate-700" role="status">{{ __('Docket :version is up to date.', ['version' => $releaseUpdate['current']]) }}</p>
                                @endif
                            @endif
                        </div>
                    @endif
                </div>
            </section>

            @if (session('status'))
                <p role="status" class="rounded-lg border border-teal-200 bg-teal-50 p-4 text-sm text-teal-900">{{ session('status') }}</p>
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

            <section aria-labelledby="reset-heading" class="rounded-lg border-2 border-red-300 bg-red-50 p-4 shadow sm:p-8">
                <h2 id="reset-heading" class="text-lg font-semibold text-red-950">{{ __('Danger zone: reset Docket') }}</h2>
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
                </div>
            </section>

        </div>
    </div>
</x-app-layout>
