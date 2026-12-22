<x-settings-layout :section="$section">
    <form method="post" action="{{ route('settings.features.update') }}" class="space-y-6">
        @csrf
        @method('put')
        <p class="text-sm text-slate-600">{{ __('Turn off what you do not use. Nothing is deleted.') }}</p>
        <x-input-error :messages="$errors->get('features')" />

        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($features->offered() as $feature)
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

        <x-primary-button>{{ __('Save') }}</x-primary-button>
    </form>
</x-settings-layout>
