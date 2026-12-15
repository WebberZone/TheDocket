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
                <input type="hidden" name="{{ $name }}" value="0">
                <input id="{{ $name }}" name="{{ $name }}" type="checkbox" value="1"
                    @checked(old($name, $settings->forInput($key)) === '1')
                    class="mt-2 rounded border-slate-300 text-teal-700 shadow-sm focus:ring-teal-500">
            @else
                <x-text-input id="{{ $name }}" name="{{ $name }}" type="{{ $field['type'] === 'int' ? 'number' : 'text' }}" class="mt-1 block w-full"
                    :value="old($name, $settings->forInput($key))" :required="$field['type'] === 'int' || $field['type'] === 'list_int'" />
            @endif
            <p class="mt-1 text-sm text-slate-500">{{ __($field['help']) }}</p>
            <x-input-error class="mt-2" :messages="$errors->get($name)" />
        </div>
    @endforeach

    <div class="flex items-center gap-4">
        <x-primary-button>{{ __('Save') }}</x-primary-button>
    </div>
</form>
