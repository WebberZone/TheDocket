<x-settings-layout :section="$section">
    <x-input-error :messages="$errors->all()" />

    @if (session('email_token'))
        <section class="rounded-lg border border-amber-300 bg-amber-50 p-6 text-sm">
            <p class="font-medium text-slate-900">{{ __('Your new intake token. Copy it now: Docket does not show it again, and any earlier token has stopped working.') }}</p>
            <p class="mt-2 break-all font-mono" id="email-token">{{ session('email_token') }}</p>
            <button type="button" data-copy-target="#email-token" class="mt-2 rounded-md border border-slate-300 bg-white px-3 py-1.5">{{ __('Copy token') }}</button>
        </section>
    @endif

    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-slate-900">{{ __('Setup') }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('Point a mail route, such as a Cloudflare Email Worker, at the intake address below.') }}</p>
        <p class="mt-2 break-all text-sm"><span class="font-medium">{{ __('Intake address:') }}</span> <span class="font-mono">{{ route('email.inbound') }}</span></p>
        @if ($inbox->last())
            <p class="mt-2 text-sm text-slate-600" role="status">{{ __('Latest message (:date): :outcome', ['date' => \Illuminate\Support\Carbon::parse($inbox->last()['at'])->format('j F Y H:i'), 'outcome' => $inbox->last()['outcome']]) }}</p>
        @endif

        <form method="post" action="{{ route('email.configure') }}" class="mt-5 space-y-4 text-sm">
            @csrf
            <div>
                <label for="address" class="block font-medium text-slate-700">{{ __('Capture address') }}</label>
                <input id="address" name="address" type="email" value="{{ old('address', $inbox->address()) }}" placeholder="save@inbox.example.com" class="mt-1 block w-full max-w-md rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                @if ($inbox->address() !== '')
                    <button type="button" data-copy-target="#address" class="mt-2 rounded-md border border-slate-300 px-3 py-1.5">{{ __('Copy address') }}</button>
                @endif
            </div>
            <div>
                <label for="authserv" class="block font-medium text-slate-700">{{ __('Mail server that checks senders') }}</label>
                <input id="authserv" name="authserv" type="text" value="{{ old('authserv', $inbox->authserv()) }}" class="mt-1 block w-full max-w-md rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                <p class="mt-1 text-slate-500">{{ __('The first word of the Authentication-Results header your mail route adds. Cloudflare uses mx.cloudflare.net.') }}</p>
            </div>
            <x-primary-button>{{ __('Save settings') }}</x-primary-button>
        </form>

        <form method="post" action="{{ route('email.token') }}" class="mt-5" @if ($inbox->hasToken()) data-confirm="{{ __('Replace the intake token? The current one stops working at once.') }}" @endif>
            @csrf
            <button type="submit" class="rounded-md border border-slate-300 px-4 py-2 text-sm">{{ $inbox->hasToken() ? __('Replace intake token') : __('Create intake token') }}</button>
        </form>

        <h3 class="mt-6 font-medium text-slate-900">{{ __('Your sending addresses') }}</h3>
        <p class="mt-1 text-sm text-slate-600">{{ __('Only mail from a verified address here is accepted. To verify one, send a message from it to the capture address with its code in the subject.') }}</p>
        <ul class="mt-3 space-y-2 text-sm">
            @foreach ($inbox->senders() as $sender)
                <li class="flex flex-wrap items-center gap-3">
                    <span class="break-all font-medium">{{ $sender['address'] }}</span>
                    @if ($sender['verified'])
                        <span class="text-teal-800">{{ __('Verified') }}</span>
                    @else
                        <span class="text-slate-600">{{ __('Code:') }} <code>{{ $sender['code'] }}</code></span>
                    @endif
                    <form method="post" action="{{ route('email.senders.destroy') }}">
                        @csrf
                        @method('delete')
                        <input type="hidden" name="sender" value="{{ $sender['address'] }}">
                        <button type="submit" class="text-red-700 underline underline-offset-2">{{ __('Remove') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
        <form method="post" action="{{ route('email.senders.store') }}" class="mt-3 flex flex-wrap items-end gap-3 text-sm">
            @csrf
            <div>
                <label for="sender" class="block font-medium text-slate-700">{{ __('Add an address') }}</label>
                <input id="sender" name="sender" type="email" required class="mt-1 block rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
            </div>
            <button type="submit" class="rounded-md border border-slate-300 px-4 py-2">{{ __('Add') }}</button>
        </form>
    </section>

    <p class="text-sm"><a href="{{ route('email.index') }}" class="text-teal-800 underline underline-offset-2">{{ __('Messages waiting') }}</a></p>
</x-settings-layout>
