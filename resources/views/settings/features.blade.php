<x-settings-layout :section="$section">
    <form method="post" action="{{ route('settings.features.update') }}" class="space-y-6">
        @csrf
        @method('put')
        <p class="text-sm text-slate-600">{{ __('Turn off what you do not use. Nothing is deleted.') }}</p>
        <x-input-error :messages="$errors->get('features')" />

        {{-- They only flip the switches; Save keeps them. Hidden without JavaScript. --}}
        <div class="flex flex-wrap gap-2" data-switch-all-controls hidden>
            <x-secondary-button type="button" data-switch-all="on">{{ __('Turn all on') }}</x-secondary-button>
            <x-secondary-button type="button" data-switch-all="off">{{ __('Turn all off') }}</x-secondary-button>
        </div>

        <ul class="grid gap-4 sm:grid-cols-2">
            @foreach ($features->offeredByLabel() as $feature)
                <li class="flex items-start gap-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $feature->area()->chip() }}">
                        <x-icon :name="$feature->area()->icon()" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <label for="feature-{{ $feature->value }}" class="font-semibold text-slate-900">{{ __($feature->label()) }}</label>
                        <p id="feature-{{ $feature->value }}-description" class="mt-1 text-sm text-slate-600">{{ __($feature->description()) }}</p>
                    </div>
                    <x-toggle :name="'features['.$feature->value.']'" :id="'feature-'.$feature->value" fallback="0"
                        :checked="$features->enabled($feature)" :aria-describedby="'feature-'.$feature->value.'-description'" />
                </li>
            @endforeach
        </ul>

        {{-- Stays in reach: the list is taller than most screens. --}}
        <div class="sticky bottom-0 z-20 -mx-2 border-t border-slate-200 bg-slate-100/95 px-2 py-3">
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </div>
    </form>
</x-settings-layout>
