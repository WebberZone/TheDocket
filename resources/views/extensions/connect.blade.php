<x-guest-layout>
    <h1 class="text-xl font-semibold text-slate-900">{{ __('Connect a browser extension') }}</h1>
    <p class="mt-3 text-sm text-slate-600">{{ __('WebberZone Docket – Save to Docket for :browser is asking to use your Docket library.', ['browser' => $browser]) }}</p>
    <p class="mt-3 text-sm font-medium text-slate-800">{{ __('It will be able to:') }}</p>
    <ul class="mt-1 list-disc pl-5 text-sm text-slate-600">
        <li>{{ __('Save the pages you choose to your library.') }}</li>
    </ul>
    <p class="mt-3 text-sm text-slate-600">{{ __('It cannot read your library or change your settings. You can disconnect it in Settings → Security. Only allow this if you have just asked your extension to connect.') }}</p>

    <form method="post" action="{{ route('extensions.approve') }}" class="mt-4">
        @csrf
        @foreach ($data as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <x-input-label for="name" :value="__('Name for this connection (optional)')" />
        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" maxlength="100" placeholder="{{ __('e.g. Work laptop') }}" />
        <div class="mt-4 flex justify-end gap-3">
            {{-- Belongs to the other form, so Enter in the name field means Allow. --}}
            <x-secondary-button type="submit" name="allow" value="0" form="cancel-connection">{{ __('Cancel') }}</x-secondary-button>
            <x-primary-button name="allow" value="1">{{ __('Allow') }}</x-primary-button>
        </div>
    </form>

    <form id="cancel-connection" method="post" action="{{ route('extensions.approve') }}">
        @csrf
        @foreach ($data as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
    </form>
</x-guest-layout>
