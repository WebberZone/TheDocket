@if (\App\Support\PasskeySite::supports(config('app.url')))
    <div class="mt-6 border-t border-slate-200 pt-4">
        <x-secondary-button class="w-full justify-center" data-passkey-login data-options-url="{{ route('passkey.login-options') }}" data-url="{{ route('passkey.login') }}">
            {{ __('Sign in with a passkey') }}
        </x-secondary-button>
        <p class="mt-2 text-sm text-red-700" role="alert" data-passkey-status></p>
    </div>
@endif
