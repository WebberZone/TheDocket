<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Addons" :title="__('Add-ons')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if (session('addon_status'))
                <p role="status" class="rounded-md bg-emerald-50 p-4 text-sm text-emerald-900">{{ session('addon_status') }}</p>
            @endif
            @if ($errors->any())
                <ul role="alert" class="rounded-md bg-red-50 p-4 text-sm text-red-900">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($paused)
                <p role="status" class="rounded-md bg-amber-50 p-4 text-sm text-amber-900">{{ __('Folder add-ons are disabled for recovery. You can turn off individual add-ons here before resuming from the server.') }}</p>
            @endif

            <section aria-labelledby="install-addon" class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <h2 id="install-addon" class="text-lg font-medium text-slate-900">{{ __('Install an add-on') }}</h2>
                <p class="mt-2 text-sm text-slate-700">{{ __('Add-ons run with full access to your :app installation, including your data and credentials. Install add-ons only from authors you trust.', ['app' => \App\Support\Branding::name()]) }}</p>
                <form method="post" action="{{ route('addons.install', [], false) }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <x-input-label for="addon-archive" :value="__('Add-on ZIP')" />
                        <input type="file" id="addon-archive" name="archive" accept=".zip,application/zip" required class="mt-2 block w-full text-sm text-slate-700 file:mr-4 file:rounded-md file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="trust" value="1" required class="rounded">
                        {{ __('I trust this add-on to run on my server.') }}
                    </label>
                    <x-primary-button>{{ __('Install add-on') }}</x-primary-button>
                </form>
            </section>

            <section aria-labelledby="installed-addons" class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="installed-addons" class="text-lg font-medium text-slate-900">{{ __('Installed add-ons') }}</h2>
                    @can(\App\Enums\Permission::RunTools->value)
                        <a href="{{ route('tools.index', [], false) }}#updates-heading" class="text-sm font-medium text-teal-700 underline">{{ __('Check for updates in Tools') }}</a>
                    @endcan
                </div>
                @forelse ($addons as $id => ['manifest' => $manifest, 'update' => $update, 'state' => $state])
                    @php($enabled = $state['enabled'] ?? true)
                    <article class="mt-4 border-t border-slate-200 pt-4">
                        <h3 class="break-words font-semibold text-slate-900">{{ $manifest?->name ?? $id }}</h3>
                        @if ($manifest)
                            <p class="mt-1 break-words text-sm text-slate-600">{{ __('Version :version by :author', ['version' => $manifest->version, 'author' => $manifest->author]) }}</p>
                        @endif
                        @if (! empty($state['error']))
                            <p role="alert" class="mt-2 text-sm text-red-800">{{ __($state['error']) }}</p>
                        @endif
                        @if ($manifest && ! $manifest->requires->allows(\App\Support\Docket::VERSION))
                            <p class="mt-2 text-sm text-amber-800">{{ __('This add-on needs Docket :docket and PHP :php. You have Docket :version and PHP :current.', ['docket' => $manifest->requires->docket, 'php' => $manifest->requires->php, 'version' => \App\Support\Docket::VERSION, 'current' => PHP_VERSION]) }}</p>
                        @elseif (! empty($state['error']))
                            <p class="mt-2 text-sm text-slate-600">{{ __('The reason is in the server log, storage/logs/laravel.log.') }}</p>
                        @endif
                        @include('addons.update', ['id' => $id, 'update' => $update, 'paused' => $paused])
                        <div class="mt-4 flex flex-wrap items-center gap-4">
                            <form method="post" action="{{ route('addons.enabled', $id, false) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                <label for="enabled-{{ $id }}" class="text-sm text-slate-700">{{ __('Enabled') }}</label>
                                <x-toggle name="enabled" id="enabled-{{ $id }}" fallback="0" :checked="$enabled" :disabled="! $enabled && ($paused || ! $manifest)" data-autosubmit />
                                <noscript><x-secondary-button type="submit">{{ __('Save status') }}</x-secondary-button></noscript>
                            </form>
                            @if ($manifest)
                                <form method="post" action="{{ route('addons.automatic', $id, false) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <label for="automatic-{{ $id }}" class="text-sm text-slate-700">{{ __('Automatic updates') }}</label>
                                    <x-toggle name="automatic" id="automatic-{{ $id }}" fallback="0" :checked="$state['automatic'] ?? false" data-autosubmit />
                                    <noscript><x-secondary-button type="submit">{{ __('Save updates preference') }}</x-secondary-button></noscript>
                                </form>
                            @endif
                            <form method="post" action="{{ route('addons.delete', $id, false) }}">
                                @csrf
                                @method('DELETE')
                                <x-danger-button>{{ __('Delete add-on') }}</x-danger-button>
                            </form>
                        </div>
                    </article>
                @empty
                    <p class="mt-2 text-sm text-slate-600">{{ __('No folder add-ons are installed.') }}</p>
                @endforelse
            </section>
        </div>
    </div>
</x-app-layout>
