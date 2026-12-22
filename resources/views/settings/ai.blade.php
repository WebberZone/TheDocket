<x-settings-layout :section="$section">
    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-slate-900">{{ __('AI summaries and tag suggestions') }}</h2>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Off until you turn it on. When you press Generate summary or Suggest tags on an article, its title and saved text (up to :count characters) are sent to :provider using your key, and for tags the names of your tags too. Nothing is sent at any other time. :provider charges your account for each request.', ['count' => number_format((int) config('docket.ai.max_input_chars')), 'provider' => $ai->provider()->label()]) }}</p>
        @if ($ai->provider() === \App\Services\Ai\Provider::OpenRouter)
            <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('OpenRouter passes them on to the company that hosts the model you name.') }}</p>
        @endif

        <form method="post" action="{{ route('ai.update') }}" class="mt-4 max-w-xl space-y-4">
            @csrf
            @method('put')
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="enabled" value="1" class="rounded border-slate-300" @checked($ai->wanted())>
                {{ __('Turn on AI actions') }}
            </label>
            <div>
                <x-input-label for="provider" :value="__('Send articles to')" />
                <select id="provider" name="provider" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm">
                    @foreach (\App\Services\Ai\Provider::cases() as $provider)
                        <option value="{{ $provider->value }}" @selected(old('provider', $ai->provider()->value) === $provider->value)>{{ $provider->label() }}</option>
                    @endforeach
                </select>
                <x-input-error class="mt-2" :messages="$errors->get('provider')" />
            </div>
            @foreach (\App\Services\Ai\Provider::cases() as $provider)
                <fieldset class="space-y-3 rounded-md border border-slate-200 p-4">
                    <legend class="px-1 text-sm font-medium text-slate-900">{{ $provider->label() }}</legend>
                    <div>
                        <x-input-label for="model-{{ $provider->value }}" :value="__('Model')" />
                        <x-text-input id="model-{{ $provider->value }}" name="models[{{ $provider->value }}]" type="text" class="mt-1 block w-full" :value="old('models.'.$provider->value, $ai->model($provider))" />
                        <x-input-error class="mt-2" :messages="$errors->get('models.'.$provider->value)" />
                    </div>
                    <div>
                        <x-input-label for="api-key-{{ $provider->value }}" :value="__('API key')" />
                        <x-text-input id="api-key-{{ $provider->value }}" name="api_keys[{{ $provider->value }}]" type="password" autocomplete="off" class="mt-1 block w-full" />
                        <p class="mt-1 text-sm text-slate-600">{{ $ai->apiKey($provider) === null ? __('No key is stored.') : __('A key is stored, encrypted. Leave blank to keep it.') }}</p>
                        <x-input-error class="mt-2" :messages="$errors->get('api_keys.'.$provider->value)" />
                    </div>
                    @if ($ai->apiKey($provider) !== null)
                        <button type="submit" form="remove-key-{{ $provider->value }}" class="text-sm text-red-700 underline underline-offset-2">{{ __('Remove the key') }}</button>
                    @endif
                </fieldset>
            @endforeach
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </form>

        @foreach (\App\Services\Ai\Provider::cases() as $provider)
            @if ($ai->apiKey($provider) !== null)
                <form id="remove-key-{{ $provider->value }}" method="post" action="{{ route('ai.key.destroy') }}" data-confirm="{{ __('Remove the stored :provider API key?', ['provider' => $provider->label()]) }}">
                    @csrf
                    @method('delete')
                    <input type="hidden" name="provider" value="{{ $provider->value }}">
                </form>
            @endif
        @endforeach
    </section>
</x-settings-layout>
