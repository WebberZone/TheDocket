<x-settings-layout :section="$section">
    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <div class="max-w-xl">
            <section aria-labelledby="mail-heading">
                <header>
                    <h2 id="mail-heading" class="text-lg font-medium text-slate-900">{{ __('Email') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('Docket sends email for password resets and backup failure alerts. Use the SMTP details from your email provider (your host, Gmail, Brevo, Mailgun, Fastmail and so on).') }}</p>
                </header>

                @if (session('mail_test_status'))
                    <p class="mt-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800" role="status">{{ session('mail_test_status') }}</p>
                @endif
                @if (session('mail_test_error'))
                    <p class="mt-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">{{ session('mail_test_error') }}</p>
                @endif

                @if ($mailSettings['driver'] === 'smtp')
                    <p class="mt-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ __('Email is set to send through SMTP.') }}</p>
                @elseif ($mailSettings['driver'] === 'sendmail')
                    <p class="mt-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ __('Email is set to use this server’s own mail program. For reliable delivery, SMTP through an email provider is better.') }}</p>
                @else
                    <p class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{{ __('Email is not being sent: messages are only written to a log file. Choose SMTP (best) or Server mail below to send real email.') }}</p>
                @endif

                <form method="post" action="{{ route('settings.mail.update') }}" class="mt-6 space-y-5">
                    @csrf
                    @method('put')
                    <div>
                        <x-input-label for="mail_driver" :value="__('Send email using')" />
                        <select id="mail_driver" name="driver" class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                            <option value="smtp" @selected(old('driver', $mailSettings['driver']) === 'smtp')>{{ __('SMTP (recommended)') }}</option>
                            <option value="sendmail" @selected(old('driver', $mailSettings['driver']) === 'sendmail') @disabled(! $sendmailAvailable)>{{ $sendmailAvailable ? __('Server mail (no setup, may land in spam)') : __('Server mail (not available on this server)') }}</option>
                            <option value="log" @selected(old('driver', $mailSettings['driver']) === 'log')>{{ __('Log only (nothing is sent)') }}</option>
                        </select>
                        <x-input-error class="mt-2" :messages="$errors->get('driver')" />
                    </div>
                    <p class="text-sm text-slate-500">{{ __('SMTP details below are only needed for SMTP. Server mail needs just the From address.') }}</p>
                    <div>
                        <x-input-label for="mail_host" :value="__('SMTP host')" />
                        <x-text-input id="mail_host" name="host" type="text" class="mt-1 block w-full" :value="old('host', $mailSettings['host'])" maxlength="255" placeholder="smtp.example.com" autocomplete="off" />
                        <x-input-error class="mt-2" :messages="$errors->get('host')" />
                    </div>
                    <div>
                        <x-input-label for="mail_port" :value="__('Port')" />
                        <x-text-input id="mail_port" name="port" type="number" min="1" max="65535" class="mt-1 block w-full" :value="old('port', $mailSettings['port'])" placeholder="587" autocomplete="off" />
                        <p class="mt-1 text-sm text-slate-500">{{ __('Usually 587 with TLS, or 465 with SSL. Port 25 and 2525 are used without encryption by some providers.') }}</p>
                        <x-input-error class="mt-2" :messages="$errors->get('port')" />
                    </div>
                    <div>
                        <x-input-label for="mail_encryption" :value="__('Encryption')" />
                        <select id="mail_encryption" name="encryption" class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
                            <option value="tls" @selected(old('encryption', $mailSettings['encryption']) === 'tls')>{{ __('TLS / STARTTLS (port 587)') }}</option>
                            <option value="ssl" @selected(old('encryption', $mailSettings['encryption']) === 'ssl')>{{ __('SSL (port 465)') }}</option>
                            <option value="none" @selected(old('encryption', $mailSettings['encryption']) === 'none')>{{ __('None') }}</option>
                        </select>
                        <x-input-error class="mt-2" :messages="$errors->get('encryption')" />
                    </div>
                    <div>
                        <x-input-label for="mail_username" :value="__('Username')" />
                        <x-text-input id="mail_username" name="username" type="text" class="mt-1 block w-full" :value="old('username', $mailSettings['username'])" maxlength="255" autocomplete="off" />
                        <x-input-error class="mt-2" :messages="$errors->get('username')" />
                    </div>
                    <div>
                        <x-input-label for="mail_password" :value="__('Password')" />
                        <x-text-input id="mail_password" name="password" type="password" class="mt-1 block w-full" value="" autocomplete="new-password" />
                        @if ($mailSettings['password_configured'])
                            <p class="mt-1 text-sm text-emerald-700">{{ __('A password is saved. Leave blank to keep it, or enter a replacement.') }}</p>
                            <label class="mt-2 flex items-center gap-2 text-sm text-slate-600">
                                <input type="checkbox" name="remove_password" value="1" class="rounded border-slate-300 text-teal-700 shadow-sm focus:ring-teal-500">
                                {{ __('Remove the saved password') }}
                            </label>
                        @endif
                        <p class="mt-1 text-sm text-slate-500">{{ __('Some providers need an app password or SMTP key instead of your normal login password.') }}</p>
                        <x-input-error class="mt-2" :messages="$errors->get('password')" />
                    </div>
                    <div>
                        <x-input-label for="mail_from_address" :value="__('From address')" />
                        <x-text-input id="mail_from_address" name="from_address" type="email" class="mt-1 block w-full" :value="old('from_address', $mailSettings['from_address'])" required maxlength="255" placeholder="docket@yourdomain.com" autocomplete="off" />
                        <p class="mt-1 text-sm text-slate-500">{{ __('Must be an address your provider allows you to send from.') }}</p>
                        <x-input-error class="mt-2" :messages="$errors->get('from_address')" />
                    </div>
                    <div>
                        <x-input-label for="mail_from_name" :value="__('From name')" />
                        <x-text-input id="mail_from_name" name="from_name" type="text" class="mt-1 block w-full" :value="old('from_name', $mailSettings['from_name'])" maxlength="255" autocomplete="off" />
                        <x-input-error class="mt-2" :messages="$errors->get('from_name')" />
                    </div>
                    <p class="text-sm text-slate-500">{{ __('The password is encrypted in the database with this installation’s APP_KEY and is never shown again. Server MAIL_* environment settings are used until you save here.') }}</p>
                    <div class="flex items-center gap-4">
                        <x-primary-button>{{ __('Save email settings') }}</x-primary-button>
                    </div>
                </form>

                <form method="post" action="{{ route('settings.mail.test') }}" class="mt-4">
                    @csrf
                    <button type="submit" class="cursor-pointer text-sm font-medium text-teal-700 underline">{{ __('Send a test email to :email', ['email' => auth()->user()->email]) }}</button>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Save your changes first; the test uses the saved settings.') }}</p>
                </form>

                @if ($mailSettings['saved'])
                    <form method="post" action="{{ route('settings.mail.destroy') }}" class="mt-4" data-confirm="{{ __('Remove the saved email settings? Server environment settings, if present, will apply instead.') }}">
                        @csrf
                        @method('delete')
                        <button type="submit" class="cursor-pointer text-sm font-medium text-red-700 underline">{{ __('Remove saved email settings') }}</button>
                    </form>
                @endif
            </section>
        </div>
    </div>
</x-settings-layout>
