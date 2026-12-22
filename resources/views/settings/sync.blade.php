<x-settings-layout :section="$section">
    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-slate-900">{{ __('Highlight sync') }}</h2>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Sends your highlights and notes, with each article\'s title and link, to the services you turn on: every hour, and when you press Sync now. It only sends; deleting a highlight here leaves the copy there.') }}</p>

        <form method="post" action="{{ route('sync.update') }}" class="mt-4 max-w-xl space-y-6">
            @csrf
            @method('put')
            @foreach (\App\Services\Sync\SyncSettings::SERVICES as $service => $name)
                <fieldset class="space-y-2">
                    <label class="flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" name="{{ $service }}" value="1" class="rounded border-slate-300" @checked($sync->wanted($service))>
                        {{ __('Send to :service', ['service' => $name]) }}
                    </label>
                    <x-input-label for="{{ $service }}_token" :value="__(':service token', ['service' => $name])" />
                    <x-text-input id="{{ $service }}_token" name="{{ $service }}_token" type="password" autocomplete="off" class="block w-full" />
                    <p class="text-sm text-slate-600">{{ $sync->token($service) === null ? __('No token is stored.') : __('A token is stored, encrypted. Leave blank to keep it.') }}</p>
                    <x-input-error :messages="$errors->get($service.'_token')" />
                    @if ($service === 'notion')
                        <x-input-label for="notion_parent" :value="__('Notion page to put articles under')" />
                        <x-text-input id="notion_parent" name="notion_parent" type="text" class="block w-full" :value="old('notion_parent', $sync->notionParent())" />
                        <p class="text-sm text-slate-600">{{ __('Create an internal integration in Notion, share this page with it, then paste the page link here.') }}</p>
                        <x-input-error :messages="$errors->get('notion_parent')" />
                    @endif
                    @if ($sync->lastResult($service) !== null)
                        <p class="text-sm text-slate-600">{{ __('Last sync, :result', ['result' => $sync->lastResult($service)]) }}</p>
                    @endif
                </fieldset>
            @endforeach
            <fieldset class="space-y-2">
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" name="obsidian" value="1" class="rounded border-slate-300" @checked($sync->obsidian())>
                    {{ __('Let the Obsidian script read highlights') }}
                </label>
                <p class="text-sm text-slate-600">{{ __('Obsidian keeps its notes on your computer, so run clients/obsidian-sync.mjs there with an API token from Settings, Security. While this is on, any of your API tokens can read your highlights.') }}</p>
            </fieldset>
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </form>

        <div class="mt-4 flex flex-wrap gap-4">
            @if ($sync->enabled('readwise') || $sync->enabled('notion'))
                <form method="post" action="{{ route('sync.now') }}">
                    @csrf
                    <x-secondary-button type="submit">{{ __('Sync now') }}</x-secondary-button>
                </form>
            @endif
            @foreach (\App\Services\Sync\SyncSettings::SERVICES as $service => $name)
                @if ($sync->token($service) !== null)
                    <form method="post" action="{{ route('sync.token.destroy') }}" data-confirm="{{ __('Remove the stored :service token?', ['service' => $name]) }}">
                        @csrf
                        @method('delete')
                        <input type="hidden" name="service" value="{{ $service }}">
                        <button type="submit" class="text-sm text-red-700 underline underline-offset-2">{{ __('Remove the :service token', ['service' => $name]) }}</button>
                    </form>
                @endif
            @endforeach
        </div>
    </section>
</x-settings-layout>
