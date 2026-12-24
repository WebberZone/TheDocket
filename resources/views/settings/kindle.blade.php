<x-settings-layout :section="$section">
    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <p class="text-sm text-slate-600">{{ __('Send to Kindle emails an article as a book to your Kindle library.') }}</p>
        <p class="mt-2 text-sm text-slate-600 wrap-anywhere">{{ __('In your Amazon account, add :address to the approved senders.', ['address' => config('mail.from.address')]) }}</p>
        @if (config('mail.default') === 'log')
            <p class="mt-2 text-sm text-amber-800">{{ __('Outgoing email is not set up, so nothing reaches your Kindle until it is.') }}</p>
        @endif
        @if (! \App\Http\Middleware\RequirePassword::recentlyConfirmed())
            @if ($kindle->address())
                <p class="mt-4 text-sm text-slate-700">{{ __('Books go to :address.', ['address' => $kindle->address()]) }}</p>
            @endif
            <x-password-first :section="$section" class="mt-4" />
        @else
        <form method="post" action="{{ route('kindle.update') }}" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            @method('put')
            <div>
                <x-input-label for="kindle_email" :value="__('Your @kindle.com address')" />
                <x-text-input id="kindle_email" name="kindle_email" type="email" class="mt-1 block w-72 max-w-full" :value="old('kindle_email', $kindle->address())" />
            </div>
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </form>
        <x-input-error class="mt-2" :messages="$errors->get('kindle_email')" />
        @endif
    </section>
</x-settings-layout>
