<x-settings-layout :section="$section">
    <x-input-error :messages="$errors->all()" />

    @if (session('email_token'))
        <section class="rounded-lg border border-amber-300 bg-amber-50 p-6 text-sm">
            <p class="font-medium text-slate-900">{{ __('Your new intake token. Copy it now: Docket does not show it again, and any earlier token has stopped working.') }}</p>
            <p class="mt-2 break-all font-mono" id="email-token">{{ session('email_token') }}</p>
            <button type="button" data-copy-target="#email-token" class="mt-2 rounded-md border border-slate-300 bg-white px-3 py-1.5">{{ __('Copy token') }}</button>
        </section>
    @endif

    @php
        $verified = collect($inbox->senders())->contains(fn (array $sender): bool => (bool) $sender['verified']);
        $steps = [
            1 => [__('Choose an address'), $inbox->address() !== ''],
            2 => [__('Create the token'), $inbox->hasToken()],
            3 => [__('Add the Cloudflare worker'), $inbox->last() !== null],
            4 => [__('Verify your sending address'), $verified],
        ];
    @endphp
    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-slate-900">{{ __('Setup') }}</h2>
        <ol class="mt-4 space-y-6 text-sm">
            @foreach ($steps as $number => [$title, $done])
                <li class="flex gap-3">
                    <span @class(['flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-semibold', 'bg-teal-700 text-white' => $done, 'border border-slate-300 text-slate-700' => ! $done]) aria-hidden="true">{{ $number }}</span>
                    <div class="min-w-0 flex-1 space-y-3">
                        <h3 class="pt-1 font-medium text-slate-900">
                            {{ $title }}
                            @if ($done)
                                <span class="ml-2 rounded-full bg-teal-50 px-2 py-0.5 text-xs font-medium text-teal-800">{{ __('Done') }}</span>
                            @endif
                        </h3>

                        @if ($number === 1)
                            <form method="post" action="{{ route('email.configure') }}" class="space-y-4">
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
                                    <p class="mt-1 text-slate-500">{{ __('Keep this for Cloudflare.') }}</p>
                                </div>
                                <x-primary-button>{{ __('Save settings') }}</x-primary-button>
                            </form>
                        @elseif ($number === 2)
                            <form method="post" action="{{ route('email.token') }}" @if ($inbox->hasToken()) data-confirm="{{ __('Replace the intake token? The current one stops working at once.') }}" @endif>
                                @csrf
                                <button type="submit" class="rounded-md border border-slate-300 px-4 py-2">{{ $inbox->hasToken() ? __('Replace intake token') : __('Create intake token') }}</button>
                            </form>
                        @elseif ($number === 3)
                            <p class="text-slate-600">{{ __('The worker sends mail to the intake address below, with your token.') }}
                                <x-guide-link :slug="\App\Support\Guide::PAGES['settings.email-capture']">{{ __('Follow the guide') }}</x-guide-link></p>
                            <p class="break-all"><span class="font-medium">{{ __('Intake address:') }}</span> <span class="font-mono">{{ route('email.inbound') }}</span></p>
                            @if ($inbox->last())
                                <p class="text-slate-600" role="status">{{ __('Latest message (:date): :outcome', ['date' => \App\Support\DisplayDate::time(\Illuminate\Support\Carbon::parse($inbox->last()['at'])), 'outcome' => $inbox->last()['outcome']]) }}</p>
                            @endif
                        @else
                            <p class="text-slate-600">{{ __('Add your address, then send a message from it to the capture address with its code in the subject.') }}</p>
                            <ul class="space-y-2">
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
                            <form method="post" action="{{ route('email.senders.store') }}" class="flex flex-wrap items-end gap-3">
                                @csrf
                                <div>
                                    <label for="sender" class="block font-medium text-slate-700">{{ __('Add an address') }}</label>
                                    <input id="sender" name="sender" type="email" required class="mt-1 block rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                                </div>
                                <button type="submit" class="rounded-md border border-slate-300 px-4 py-2">{{ __('Add') }}</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    <p class="text-sm"><a href="{{ route('email.index') }}" class="text-teal-800 underline underline-offset-2">{{ __('Messages waiting') }}</a></p>
</x-settings-layout>
