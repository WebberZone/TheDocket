<x-settings-layout :section="$section">
    @php $active = collect($providers)->first(fn ($provider) => $provider->connected()); @endphp
    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-slate-900">{{ __('Outgoing email') }}</h2>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('For password resets, backup alerts and anything you choose to have emailed.') }}</p>

        @if (session('mail_test_status'))
            <p class="mt-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800" role="status">{{ session('mail_test_status') }}</p>
        @endif
        @if (session('mail_test_error'))
            <p class="mt-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ session('mail_test_error') }}</p>
        @endif

        @if ($active === null)
            <p class="mt-4 text-sm font-medium text-slate-700">
                {{ ! $mail->hasSaved() && config('mail.default') !== 'log' ? __('Sending with the server\'s own settings.') : __('Not set up: nothing is sent.') }}
            </p>
        @endif

        <form method="post" action="{{ route('settings.mail.test') }}" class="mt-4 flex max-w-xl flex-wrap items-end gap-3">
            @csrf
            <div class="min-w-0 flex-1">
                <x-input-label for="to" :value="__('Send a test email to')" />
                <x-text-input id="to" name="to" type="email" class="mt-1 block w-full" :value="old('to', auth()->user()->email)" />
            </div>
            <x-secondary-button type="submit">{{ __('Send a test email') }}</x-secondary-button>
        </form>
        <x-input-error class="mt-2" :messages="$errors->get('to')" />
        @if ($tested = $mail->tested())
            <p class="mt-2 text-sm text-slate-600">{{ __('Last successful test: :date, to :address.', ['date' => \App\Support\DisplayDate::time(\Illuminate\Support\Carbon::parse($tested['at'])), 'address' => $tested['to']]) }}</p>
        @endif
    </section>

    @php
        $groups = collect($providers)->groupBy(fn ($provider) => in_array($provider->id(), ['smtp', 'sendmail'], true) ? 'smtp' : 'api', true);
        $headings = [
            'smtp' => [__('SMTP'), __('Works with almost any email service or host. Pick this unless you have a reason not to.')],
            'api' => [__('API key'), __('For services with their own connection. Pick one if your host blocks SMTP.')],
        ];
    @endphp
    @foreach ($headings as $group => [$heading, $help])
        @continue(! $groups->has($group))
        <div class="space-y-3">
            <div>
                <h2 class="text-lg font-medium text-slate-900">{{ $heading }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $help }}</p>
            </div>
            @foreach ($groups[$group] as $provider)
                @php $prefill = $provider->prefill($preset); @endphp
                <x-connection-card kind="mail" :connection="$provider" :action="route('mail.connect', $provider->id())" :prefill="$prefill" :confirm="__('Disconnect :name? All saved email settings are removed.', ['name' => $provider->name()])">
                    @if ($provider->presets() !== [])
                        <div class="text-sm text-slate-600">
                            <p class="font-medium text-slate-700">{{ __('Your service') }}</p>
                            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                                @foreach ($provider->presets() as $id => $name)
                                    <a href="{{ route('settings.show', ['section' => 'email', 'preset' => $id]) }}#connection-{{ $provider->id() }}" @if ($preset === $id) aria-current="true" @endif
                                        @class(['text-teal-800 underline underline-offset-2', 'font-semibold' => $preset === $id])>{{ __($name) }}</a>
                                @endforeach
                            </p>
                            @if ($note = $provider->note($preset))
                                <p class="mt-2" role="status">{{ __($note) }}</p>
                            @endif
                        </div>
                    @endif
                </x-connection-card>
            @endforeach
        </div>
    @endforeach

    @unless (isset($providers['sendmail']))
        <p class="text-sm text-slate-600">{{ __('Server mail (not available on this server)') }}</p>
    @endunless
</x-settings-layout>
