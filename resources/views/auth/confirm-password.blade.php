<x-guest-layout>
    <h1 class="mb-4 text-xl font-semibold text-slate-900">{{ __('Confirm your password') }}</h1>
    <div class="mb-4 text-sm text-slate-600">
        {{ __('This part of Docket can create access tokens, change credentials or replace the application, so it asks for your password again. You will not be asked again for a few hours.') }}
    </div>

    @if (session('status'))
        <div class="mb-4 text-sm font-medium text-slate-900" role="status">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex justify-end mt-4">
            <x-primary-button>
                {{ __('Confirm') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
