<x-guest-layout>
    <div class="mb-4 text-sm text-slate-600">{{ __('Enter the code from your authenticator app, or use one of your recovery codes.') }}</div>
    <form method="post" action="{{ route('two-factor.login.store') }}">
        @csrf
        <div>
            <x-input-label for="code" :value="__('Authenticator code')" />
            <x-text-input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" autofocus class="mt-1 block w-full" />
            <x-input-error :messages="$errors->get('code')" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-input-label for="recovery_code" :value="__('Recovery code')" />
            <x-text-input id="recovery_code" name="recovery_code" type="text" autocomplete="one-time-code" class="mt-1 block w-full" />
            <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
        </div>
        <div class="mt-4 flex items-center justify-end"><x-primary-button>{{ __('Sign in') }}</x-primary-button></div>
    </form>

    @include('auth.partials.passkey')
</x-guest-layout>
