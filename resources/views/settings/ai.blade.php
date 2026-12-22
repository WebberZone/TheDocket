<x-settings-layout :section="$section">
    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-slate-900">{{ __('AI summaries and tag suggestions') }}</h2>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Off until you turn it on. When you press Generate summary or Suggest tags on an article, its title and saved text (up to :count characters) are sent to Anthropic using your key, and for tags the names of your tags too. Nothing is sent at any other time. Anthropic charges your account for each request.', ['count' => number_format((int) config('docket.ai.max_input_chars'))]) }}</p>

        <form method="post" action="{{ route('ai.update') }}" class="mt-4 max-w-xl space-y-4">
            @csrf
            @method('put')
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="enabled" value="1" class="rounded border-slate-300" @checked($ai->wanted())>
                {{ __('Turn on AI actions') }}
            </label>
            <div>
                <x-input-label for="model" :value="__('Model')" />
                <x-text-input id="model" name="model" type="text" class="mt-1 block w-full" :value="old('model', $ai->model())" required />
                <x-input-error class="mt-2" :messages="$errors->get('model')" />
            </div>
            <div>
                <x-input-label for="api_key" :value="__('Anthropic API key')" />
                <x-text-input id="api_key" name="api_key" type="password" autocomplete="off" class="mt-1 block w-full" />
                <p class="mt-1 text-sm text-slate-600">{{ $ai->apiKey() === null ? __('No key is stored.') : __('A key is stored, encrypted. Leave blank to keep it.') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('api_key')" />
            </div>
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </form>

        @if ($ai->apiKey() !== null)
            <form method="post" action="{{ route('ai.key.destroy') }}" class="mt-4" data-confirm="{{ __('Remove the stored API key?') }}">
                @csrf
                @method('delete')
                <button type="submit" class="text-sm text-red-700 underline underline-offset-2">{{ __('Remove the key') }}</button>
            </form>
        @endif
    </section>
</x-settings-layout>
