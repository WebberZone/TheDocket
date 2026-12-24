<x-settings-layout :section="$section">
    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-slate-900">{{ __('AI summaries and tag suggestions') }}</h2>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Adds two buttons to every article: ') }}<strong>{{ __('Generate summary') }}</strong>{{ __(' and ') }}<strong>{{ __('Suggest tags') }}</strong>{{ __('. Nothing runs by itself.') }}</p>
        <form method="post" action="{{ route('settings.features.update') }}" class="mt-4 flex flex-wrap items-center gap-3">
            @csrf
            @method('put')
            <label class="flex items-center gap-3 text-sm font-medium">
                <x-toggle name="features[ai]" id="features-ai" fallback="0" :checked="true" data-autosubmit />
                {{ __('AI is on') }}
            </label>
            <noscript><x-secondary-button type="submit">{{ __('Save') }}</x-secondary-button></noscript>
        </form>
    </section>

    <div class="space-y-3">
        <h2 class="text-lg font-medium text-slate-900">{{ __('Choose your AI service') }}</h2>
        <x-input-error :messages="$errors->get('provider')" />
        @foreach ($providers as $provider)
            @php $inUse = $ai->provider()?->id() === $provider->id(); @endphp
            <x-connection-card kind="ai" :connection="$provider" :action="route('ai.connect', $provider->id())" :in-use="$inUse">
                @if ($provider instanceof \App\Services\Ai\ChatGptAccount)
                    @include('settings.partials-chatgpt')
                @endif
                @if ($inUse && $ai->model() === '')
                    <p class="text-sm"><a href="#model" class="font-medium text-teal-800 underline underline-offset-2">{{ __('Go to the model list') }}</a></p>
                @endif
                @if ($provider->connected() && ! $inUse)
                    <form method="post" action="{{ route('ai.update') }}">
                        @csrf
                        @method('put')
                        <input type="hidden" name="provider" value="{{ $provider->id() }}">
                        <x-secondary-button type="submit">{{ __('Use this service') }}</x-secondary-button>
                    </form>
                @endif
            </x-connection-card>
        @endforeach
    </div>

    @if ($chosen = $ai->provider())
        @php
            $models = $chosen->models();
            $current = old('model', $ai->model());
            $recommended = $chosen->defaultModel();
            $options = $models ?? [];
            if ($options !== [] && $current !== '' && ! isset($options[$current])) {
                $options = [$current => $current] + $options;
            }
        @endphp
        <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-medium text-slate-900">{{ __('Model') }}</h2>
            <form method="post" action="{{ route('ai.update') }}" class="mt-3 max-w-xl space-y-3">
                @csrf
                @method('put')
                <input type="hidden" name="provider" value="{{ $chosen->id() }}">
                <x-input-label for="model" :value="__(':provider model', ['provider' => $chosen->name()])" />
                @if ($options === [] || $chosen->searchable())
                    <x-text-input id="model" name="model" type="text" list="models" autocomplete="off" class="block w-full" :value="$current" />
                    <datalist id="models">
                        @foreach ($options as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </datalist>
                    <p class="text-sm text-slate-600">{{ $options === [] ? __('The model list could not be loaded, so type the model\'s name.') : __('Type to search the list.') }}</p>
                @else
                    <select id="model" name="model" class="block w-full rounded-md border-slate-300 text-sm shadow-sm">
                        @if ($current === '')
                            <option value="">{{ __('Choose a model') }}</option>
                        @endif
                        @foreach ($options as $id => $name)
                            <option value="{{ $id }}" @selected($current === $id)>{{ $id === $recommended ? __(':model (Recommended)', ['model' => $name]) : $name }}</option>
                        @endforeach
                    </select>
                @endif
                <x-input-error :messages="$errors->get('model')" />
                <x-primary-button>{{ __('Save') }}</x-primary-button>
            </form>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <form method="post" action="{{ route('ai.models.refresh') }}">
                    @csrf
                    <x-secondary-button type="submit">{{ __('Refresh') }}</x-secondary-button>
                </form>
                <form method="post" action="{{ route('ai.test') }}">
                    @csrf
                    <x-secondary-button type="submit">{{ __('Test') }}</x-secondary-button>
                </form>
                <p class="text-sm text-slate-600">{{ __('Test sends one tiny request, which the provider may charge a trivial amount for.') }}</p>
            </div>
        </section>

        <details class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <summary class="cursor-pointer text-sm font-medium text-slate-900">{{ __('What gets sent?') }}</summary>
            <div class="mt-2 max-w-2xl space-y-1 text-sm text-slate-600">
                <p>{{ __('When you press Generate summary or Suggest tags on an article, its title and saved text (up to :count characters) are sent to :provider, and for tags the names of your tags too. Nothing is sent at any other time.', ['count' => number_format((int) config('docket.ai.max_input_chars')), 'provider' => $chosen->name()]) }}</p>
                <p>{{ __($chosen->billing()) }}</p>
                @if ($chosen->privacyNote() !== null)
                    <p>{{ __($chosen->privacyNote()) }}</p>
                @endif
            </div>
        </details>
    @endif
</x-settings-layout>
