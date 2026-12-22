<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold leading-tight text-slate-800">{{ __('Email capture') }}</h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Email a link or forward a newsletter to your capture address, then choose here what to save.') }}</p>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <p class="rounded-lg border border-teal-200 bg-teal-50 p-4 text-sm text-teal-900" role="status">{{ session('status') }}</p>
            @endif
            <x-input-error :messages="$errors->all()" />

            @if (session('email_token'))
                <section class="rounded-lg border border-amber-300 bg-amber-50 p-6 text-sm">
                    <p class="font-medium text-slate-900">{{ __('Your new intake token. Copy it now: Docket does not show it again, and any earlier token has stopped working.') }}</p>
                    <p class="mt-2 break-all font-mono" id="email-token">{{ session('email_token') }}</p>
                    <button type="button" data-copy-target="#email-token" class="mt-2 rounded-md border border-slate-300 bg-white px-3 py-1.5">{{ __('Copy token') }}</button>
                </section>
            @endif

            @forelse ($captures as $capture)
                <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-medium text-slate-900">{{ $capture->subject !== '' ? $capture->subject : __('(no subject)') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $capture->author ? $capture->author.' · ' : '' }}{{ $capture->sender }} · {{ $capture->created_at?->format('j F Y') }}</p>

                    <form id="capture-{{ $capture->id }}" method="post" action="{{ route('email.save', $capture) }}" class="mt-4 space-y-2 text-sm">
                        @csrf
                        @if ($capture->html !== null)
                            <label class="flex items-start gap-2">
                                <input type="checkbox" name="article" value="1" @checked(count($capture->links ?? []) !== 1) class="mt-0.5 rounded border-slate-300 text-teal-700 focus:ring-teal-500">
                                <span>{{ __('Save the email itself as an article') }}</span>
                            </label>
                        @endif
                        @foreach ($capture->links ?? [] as $position => $link)
                            <label class="flex items-start gap-2">
                                <input type="checkbox" name="links[]" value="{{ $position }}" @checked(count($capture->links) === 1) class="mt-0.5 rounded border-slate-300 text-teal-700 focus:ring-teal-500">
                                <span class="min-w-0">
                                    @if ($link['title'])
                                        <span class="block text-slate-900">{{ $link['title'] }}</span>
                                    @endif
                                    <span class="block break-all text-slate-500">{{ $link['url'] }}</span>
                                </span>
                            </label>
                        @endforeach
                        @if ($capture->html === null && empty($capture->links))
                            <p class="text-slate-600">{{ __('No links were found in this message, so there is nothing to save.') }}</p>
                        @endif
                    </form>

                    <div class="mt-4 flex flex-wrap gap-3">
                        @if ($capture->html !== null || ! empty($capture->links))
                            <x-primary-button form="capture-{{ $capture->id }}">{{ __('Save to Inbox') }}</x-primary-button>
                        @endif
                        <form method="post" action="{{ route('email.dismiss', $capture) }}">
                            @csrf
                            @method('delete')
                            <button type="submit" class="rounded-md border border-slate-300 px-4 py-2 text-sm">{{ __('Dismiss') }}</button>
                        </form>
                    </div>
                </section>
            @empty
                <div class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-slate-500">
                    {{ __('No email is waiting.') }}
                </div>
            @endforelse

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Setup') }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __('Docket does not receive mail itself. Point a mail route, such as a Cloudflare Email Worker, at the intake address below; the Email capture guide has the steps.') }}</p>
                <p class="mt-2 break-all text-sm"><span class="font-medium">{{ __('Intake address:') }}</span> <span class="font-mono">{{ route('email.inbound') }}</span></p>
                @if ($inbox->last())
                    <p class="mt-2 text-sm text-slate-600" role="status">{{ __('Latest message (:date): :outcome', ['date' => \Illuminate\Support\Carbon::parse($inbox->last()['at'])->format('j F Y H:i'), 'outcome' => $inbox->last()['outcome']]) }}</p>
                @endif

                <form method="post" action="{{ route('email.configure') }}" class="mt-5 space-y-4 text-sm">
                    @csrf
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="enabled" value="1" @checked($inbox->enabled()) class="rounded border-slate-300 text-teal-700 focus:ring-teal-500">
                        {{ __('Accept email') }}
                    </label>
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
        </div>
    </div>
</x-app-layout>
