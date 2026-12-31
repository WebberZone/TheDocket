<form method="post" action="{{ route('settings.update') }}" class="mt-6 space-y-6">
    @csrf
    @method('patch')

    @foreach ($fields as $key => $field)
        {{-- PHP mangles dots in form data, so the field is named
             by the underscore form key, not the dotted config path. --}}
        @php($name = \App\Services\Settings::formKey($key))
        <div>
            <x-input-label for="{{ $name }}" :value="__($field['label'])" />
            @if ($field['type'] === 'boolean')
                <x-toggle class="mt-2 block" :name="$name" fallback="0" :checked="old($name, $settings->forInput($key)) === '1'" />
            @elseif ($field['type'] === 'timezone')
                <select id="{{ $name }}" name="{{ $name }}" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                    @foreach (timezone_identifiers_list() as $zone)
                        <option value="{{ $zone }}" @selected(old($name, $settings->forInput($key)) === $zone)>{{ $zone }}</option>
                    @endforeach
                </select>
            @else
                <x-text-input id="{{ $name }}" name="{{ $name }}" type="{{ $field['type'] === 'int' ? 'number' : 'text' }}" class="mt-1 block w-full"
                    :value="old($name, $settings->forInput($key))" :required="$field['type'] === 'int' || $field['type'] === 'list_int'" />
            @endif
            <p class="mt-1 text-sm text-slate-500">
                {{ __($field['help']) }}
                @isset($field['guide'])
                    <x-guide-link :slug="$field['guide']">{{ __($field['guide_label']) }}</x-guide-link>
                @endisset
            </p>
            <x-input-error class="mt-2" :messages="$errors->get($name)" />
        </div>
    @endforeach

    <div class="flex items-center gap-4">
        <x-primary-button>{{ __('Save') }}</x-primary-button>
    </div>
</form>
