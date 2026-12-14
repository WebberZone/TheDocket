<x-app-layout>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-slate-800 leading-tight">
            {{ __('Settings') }}
        </h1>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-2xl space-y-8">
                    <section>
                        <header>
                            <h2 class="text-lg font-medium text-slate-900">{{ __('Security') }}</h2>
                            <p class="mt-1 text-sm text-slate-600">{{ __('Protect password sign-ins with a code from an authenticator app. You can also use a one-time recovery code if you lose access to the app.') }}</p>
                        </header>

                        @if (auth()->user()->hasEnabledTwoFactorAuthentication())
                            <p class="mt-4 text-sm font-medium text-emerald-800">{{ __('Authenticator-app two-factor authentication is enabled.') }}</p>
                            @if (in_array(session('status'), [\Laravel\Fortify\Fortify::RECOVERY_CODES_GENERATED, \Laravel\Fortify\Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED], true))
                                <div class="mt-3 rounded-md border border-amber-200 bg-amber-50 p-4">
                                    <p class="text-sm font-medium text-amber-900">{{ __('Save these recovery codes somewhere private. Each works once, and regenerating them invalidates this set.') }}</p>
                                    <ul class="mt-2 grid gap-1 font-mono sm:grid-cols-2 text-sm">@foreach (auth()->user()->recoveryCodes() as $code)<li>{{ $code }}</li>@endforeach</ul>
                                </div>
                            @endif
                            <form method="post" action="{{ route('two-factor.regenerate-recovery-codes') }}" class="mt-3">
                                @csrf
                                <x-secondary-button type="submit">{{ __('Generate new recovery codes') }}</x-secondary-button>
                            </form>
                            <form method="post" action="{{ route('two-factor.disable') }}" class="mt-3" data-confirm="{{ __('Disable authenticator-app two-factor authentication?') }}">
                                @csrf
                                @method('delete')
                                <x-danger-button>{{ __('Disable two-factor authentication') }}</x-danger-button>
                            </form>
                        @elseif (auth()->user()->two_factor_secret && session('auth.password_confirmed_at', 0) > now()->subSeconds(config('auth.password_timeout'))->timestamp)
                            <div class="mt-4 rounded-md border border-slate-200 p-4">
                                <p class="text-sm">{{ __('Scan the QR code or enter the setup key in your authenticator app. Enter the six-digit code to confirm setup.') }}</p>
                                <div class="mt-3 max-w-48">{!! auth()->user()->twoFactorQrCodeSvg() !!}</div>
                                <p class="mt-3 break-all font-mono text-sm">{{ __('Setup key: :key', ['key' => \Laravel\Fortify\Fortify::currentEncrypter()->decrypt(auth()->user()->two_factor_secret)]) }}</p>
                                <form method="post" action="{{ route('two-factor.confirm') }}" class="mt-4 flex flex-wrap items-end gap-3">
                                    @csrf
                                    <div><x-input-label for="code" :value="__('Authenticator code')" /><x-text-input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required /></div>
                                    <x-primary-button>{{ __('Confirm setup') }}</x-primary-button>
                                </form>
                                <x-input-error class="mt-2" :messages="$errors->confirmTwoFactorAuthentication->get('code')" />
                            </div>
                        @else
                            <form method="post" action="{{ route('two-factor.enable') }}" class="mt-4">
                                @csrf
                                <x-primary-button>{{ __('Set up authenticator app') }}</x-primary-button>
                            </form>
                        @endif
                    </section>

                    <section>
                        <header>
                            <h2 class="text-lg font-medium text-slate-900">{{ __('API tokens') }}</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                {{ __('Create revocable tokens for scripts and integrations that send links to the Docket API. The iPhone Shortcut uses your signed-in session and does not need a token.') }}
                            </p>
                            <p class="mt-2 text-sm"><a class="font-medium text-teal-800 underline" href="{{ route('capture.index') }}">{{ __('Set up a way to save links') }}</a></p>
                        </header>

                        @if ($plainToken)
                            <div class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-4">
                                <p class="text-sm font-medium text-amber-900">{{ __('Your new token. Copy it now: it will not be shown again.') }}</p>
                                <input type="text" readonly value="{{ $plainToken }}" data-select-on-click
                                    class="mt-2 block w-full rounded-md border-amber-300 bg-white font-mono text-sm shadow-sm">
                            </div>
                        @endif

                        <form method="post" action="{{ route('tokens.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
                            @csrf
                            <div class="flex-1">
                                <x-input-label for="token_name" :value="__('Token name')" />
                                <x-text-input id="token_name" name="name" type="text" class="mt-1 block w-full"
                                    placeholder="{{ __('e.g. Research script') }}" required maxlength="100" />
                            </div>
                            <x-primary-button>{{ __('Create token') }}</x-primary-button>
                        </form>
                        <x-input-error class="mt-2" :messages="$errors->get('name')" />

                        @if ($tokens->isNotEmpty())
                            <ul class="mt-4 divide-y divide-slate-200 rounded-md border border-slate-200">
                                @foreach ($tokens as $token)
                                    <li class="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                                        <div>
                                            <span class="font-medium text-slate-900">{{ $token->name }}</span>
                                            <span class="ml-2 text-slate-500">
                                                {{ __('created :date', ['date' => $token->created_at?->format('j M Y')]) }},
                                                {{ $token->last_used_at ? __('last used :when', ['when' => $token->last_used_at->diffForHumans()]) : __('never used') }}
                                            </span>
                                        </div>
                                        <form method="post" action="{{ route('tokens.destroy', $token->id) }}"
                                            data-confirm="{{ __('Revoke this token? Anything using it will stop working.') }}">
                                            @csrf
                                            @method('delete')
                                            <button type="submit" class="text-slate-500 hover:text-red-700">{{ __('Revoke') }}</button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                    </section>
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    <section aria-labelledby="screenshots-heading">
                        <header>
                            <h2 id="screenshots-heading" class="text-lg font-medium text-slate-900">{{ __('Screenshot previews') }}</h2>
                            <p class="mt-1 text-sm text-slate-600">{{ __('Docket uses Cloudflare Browser Run to capture a visual preview. No browser software needs to be installed on your server. The saved page URL is sent to Cloudflare, and the resulting image is stored privately in Docket.') }}</p>
                        </header>

                        @if ($cloudflareUnconfigured)
                            <div class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-3">
                                <p class="text-sm text-amber-800">
                                    {{ __('Docket is being reached through Cloudflare. Tick “Docket is behind Cloudflare” below and save, so Docket sees each visitor’s real address.') }}
                                </p>
                            </div>
                        @endif

                        <form method="post" action="{{ route('settings.update') }}" class="mt-6 space-y-6">
                            @csrf
                            @method('patch')
                            <div>
                                <x-input-label for="screenshots_enabled" :value="__('Capture browser screenshot previews')" />
                                <input type="hidden" name="screenshots_enabled" value="0">
                                <input id="screenshots_enabled" name="screenshots_enabled" type="checkbox" value="1"
                                    @checked(old('screenshots_enabled', $settings->forInput('screenshots.enabled')) === '1')
                                    class="mt-2 rounded border-slate-300 text-teal-700 shadow-sm focus:ring-teal-500">
                            </div>
                            <div>
                                <x-input-label for="screenshots_cloudflare_account_id" :value="__('Cloudflare account ID')" />
                                <x-text-input id="screenshots_cloudflare_account_id" name="screenshots_cloudflare_account_id" type="text" class="mt-1 block w-full"
                                    :value="old('screenshots_cloudflare_account_id', $settings->forInput('screenshots.cloudflare_account_id'))" autocomplete="off" />
                                <p class="mt-1 text-sm text-slate-500">{{ __('Find the account ID in your Cloudflare dashboard.') }}</p>
                                <x-input-error class="mt-2" :messages="$errors->get('screenshots_cloudflare_account_id')" />
                            </div>
                            <div>
                                <x-input-label for="screenshots_cloudflare_api_token" :value="__('Cloudflare API token')" />
                                <x-text-input id="screenshots_cloudflare_api_token" name="screenshots_cloudflare_api_token" type="password" class="mt-1 block w-full"
                                    value="" autocomplete="new-password" />
                                <p class="mt-1 text-sm text-slate-500">{{ __('Create a token with Browser Run – Edit permission. The token is encrypted with this installation’s APP_KEY and is never shown again.') }}</p>
                                @if ($cloudflareTokenConfigured)
                                    <p class="mt-1 text-sm font-medium text-emerald-700">{{ __('A token is saved securely. Enter a new token to replace it.') }}</p>
                                @endif
                                <x-input-error class="mt-2" :messages="$errors->get('screenshots_cloudflare_api_token')" />
                            </div>
                            <div class="flex items-center gap-4">
                                <x-primary-button>{{ __('Save screenshot settings') }}</x-primary-button>
                            </div>
                        </form>
                        @if ($cloudflareTokenConfigured)
                            <form method="post" action="{{ route('settings.cloudflare-token.destroy') }}" class="mt-4">
                                @csrf
                                @method('delete')
                                <button type="submit" class="cursor-pointer text-sm font-medium text-red-700 underline">{{ __('Remove saved Cloudflare API token') }}</button>
                            </form>
                        @endif
                    </section>
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    <section aria-labelledby="backups-heading">
                        <header>
                            <h2 id="backups-heading" class="text-lg font-medium text-slate-900">{{ __('Off-site backups') }}</h2>
                            <p class="mt-1 text-sm text-slate-600">{{ __('Store verified backups in an S3-compatible bucket, such as Cloudflare R2 or Backblaze B2. Docket includes the SQLite database and saved article images.') }}</p>
                        </header>

                        @if ($backupSettings['configured'])
                            <p class="mt-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ __('Backup destination is configured. Save settings, then run a backup from Tools to verify the connection.') }}</p>
                        @else
                            <p class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{{ __('Off-site backups are not configured. Add your bucket details below to enable scheduled backups.') }}</p>
                        @endif

                        <form method="post" action="{{ route('settings.backups.update') }}" class="mt-6 space-y-5">
                            @csrf
                            @method('put')
                            <div>
                                <x-input-label for="backup_bucket" :value="__('Bucket name')" />
                                <x-text-input id="backup_bucket" name="bucket" type="text" class="mt-1 block w-full" :value="old('bucket', $backupSettings['bucket'])" required maxlength="255" autocomplete="off" />
                                <x-input-error class="mt-2" :messages="$errors->get('bucket')" />
                            </div>
                            <div>
                                <x-input-label for="backup_endpoint" :value="__('S3 endpoint URL')" />
                                <x-text-input id="backup_endpoint" name="endpoint" type="url" class="mt-1 block w-full" :value="old('endpoint', $backupSettings['endpoint'])" required maxlength="255" placeholder="https://account-id.r2.cloudflarestorage.com" autocomplete="url" />
                                <x-input-error class="mt-2" :messages="$errors->get('endpoint')" />
                            </div>
                            <div>
                                <x-input-label for="backup_region" :value="__('Region')" />
                                <x-text-input id="backup_region" name="region" type="text" class="mt-1 block w-full" :value="old('region', $backupSettings['region'])" required maxlength="100" placeholder="auto" autocomplete="off" />
                                <x-input-error class="mt-2" :messages="$errors->get('region')" />
                            </div>
                            <div>
                                <x-input-label for="backup_access_key_id" :value="__('Access key ID')" />
                                <x-text-input id="backup_access_key_id" name="access_key_id" type="password" class="mt-1 block w-full" value="" autocomplete="new-password" />
                                @if ($backupSettings['access_key_configured'])
                                    <p class="mt-1 text-sm text-emerald-700">{{ __('An access key is saved. Leave blank to keep it, or enter a replacement.') }}</p>
                                @endif
                                <x-input-error class="mt-2" :messages="$errors->get('access_key_id')" />
                            </div>
                            <div>
                                <x-input-label for="backup_secret_access_key" :value="__('Secret access key')" />
                                <x-text-input id="backup_secret_access_key" name="secret_access_key" type="password" class="mt-1 block w-full" value="" autocomplete="new-password" />
                                @if ($backupSettings['secret_key_configured'])
                                    <p class="mt-1 text-sm text-emerald-700">{{ __('A secret key is saved. Leave blank to keep it, or enter a replacement.') }}</p>
                                @endif
                                <x-input-error class="mt-2" :messages="$errors->get('secret_access_key')" />
                            </div>
                            <div>
                                <x-input-label for="backup_archive_password" :value="__('Archive encryption password (optional)')" />
                                <x-text-input id="backup_archive_password" name="archive_password" type="password" class="mt-1 block w-full" value="" autocomplete="new-password" />
                                <p class="mt-1 text-sm text-slate-500">{{ __('Encrypts the backup archive itself. Keep this password separately; you need it to restore the archive.') }}</p>
                                @if ($backupSettings['archive_password_configured'])
                                    <label class="mt-2 flex items-center gap-2 text-sm text-slate-600">
                                        <input type="checkbox" name="remove_archive_password" value="1" class="rounded border-slate-300 text-teal-700 shadow-sm focus:ring-teal-500">
                                        {{ __('Remove the saved archive password') }}
                                    </label>
                                @endif
                                <x-input-error class="mt-2" :messages="$errors->get('archive_password')" />
                            </div>
                            <p class="text-sm text-slate-500">{{ __('Credentials and the archive password are encrypted in the database with this installation’s APP_KEY. Keep a secure copy of APP_KEY: without it, saved credentials cannot be decrypted. Server BACKUP_* environment settings remain supported.') }}</p>
                            <div class="flex items-center gap-4">
                                <x-primary-button>{{ __('Save backup settings') }}</x-primary-button>
                            </div>
                        </form>

                        @if ($backupSettings['access_key_configured'] || $backupSettings['secret_key_configured'])
                            <form method="post" action="{{ route('settings.backups.destroy') }}" class="mt-4" data-confirm="{{ __('Remove the saved off-site backup settings? Server environment settings, if present, will still apply.') }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="cursor-pointer text-sm font-medium text-red-700 underline">{{ __('Remove saved backup credentials') }}</button>
                            </form>
                        @endif
                    </section>
                </div>
            </div>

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

            {{-- Editable knobs --}}
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    <section>
                        <header>
                            <h2 class="text-lg font-medium text-slate-900">
                                {{ __('Application settings') }}
                            </h2>

                            <p class="mt-1 text-sm text-slate-600">
                                {{ __('Tunable knobs that override the defaults in config/docket.php.') }}
                            </p>
                        </header>

                        <form method="post" action="{{ route('settings.update') }}" class="mt-6 space-y-6">
                            @csrf
                            @method('patch')

                            @foreach ($fields as $key => $field)
                                @continue(str_starts_with($key, 'screenshots.'))
                                {{-- PHP mangles dots in form data, so the field is named
                                     by the underscore form key, not the dotted config path. --}}
                                @php($name = \App\Services\Settings::formKey($key))
                                <div>
                                    <x-input-label for="{{ $name }}" :value="__($field['label'])" />
                                    @if ($field['type'] === 'boolean')
                                        <input type="hidden" name="{{ $name }}" value="0">
                                        <input id="{{ $name }}" name="{{ $name }}" type="checkbox" value="1"
                                            @checked(old($name, $settings->forInput($key)) === '1')
                                            class="mt-2 rounded border-slate-300 text-teal-700 shadow-sm focus:ring-teal-500">
                                    @else
                                        <x-text-input id="{{ $name }}" name="{{ $name }}" type="{{ $field['type'] === 'int' ? 'number' : 'text' }}" class="mt-1 block w-full"
                                            :value="old($name, $settings->forInput($key))" :required="$field['type'] === 'int' || $field['type'] === 'list_int'" />
                                    @endif
                                    <p class="mt-1 text-sm text-slate-500">{{ __($field['help']) }}</p>
                                    <x-input-error class="mt-2" :messages="$errors->get($name)" />
                                </div>
                            @endforeach

                            <div class="flex items-center gap-4">
                                <x-primary-button>{{ __('Save') }}</x-primary-button>
                            </div>
                        </form>
                    </section>
                </div>
            </div>

            {{-- Background tasks --}}
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    <section>
                        <header>
                            <h2 class="text-lg font-medium text-slate-900">{{ __('Background tasks') }}</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                {{ __('Docket works without any of this: articles are fetched when you save them. The scheduler additionally runs backups, Pocket imports and bulk refetches.') }}
                            </p>
                        </header>

                        <div class="mt-4 space-y-4">
                            <div>
                                <h3 class="text-sm font-semibold text-slate-900">{{ __('Status') }}</h3>
                                @if ($schedulerHealthy)
                                    <p class="mt-1 text-sm text-slate-600">
                                        {{ __('Running — last ran :when.', ['when' => $schedulerLastBeat?->diffForHumans()]) }}
                                    </p>
                                @else
                                    <div class="mt-2 rounded-md border border-amber-200 bg-amber-50 p-3">
                                        <p class="text-sm text-amber-800">
                                            {{ __('Not running. Articles are still fetched when you save them, but backups, Pocket imports and bulk refetches need one of the two options below.') }}
                                        </p>
                                    </div>
                                @endif
                            </div>

                            <div>
                                <h3 class="text-sm font-semibold text-slate-900">{{ __('Option 1 — cron line (recommended)') }}</h3>
                                <p class="mt-1 text-sm text-slate-600">
                                    {{ __('Add this to your server\'s crontab or your hosting control panel\'s Cron Jobs, as the user that runs PHP:') }}
                                </p>
                                <div class="mt-2 flex items-start gap-2">
                                    <label for="cron-line" class="sr-only">{{ __('Cron schedule command') }}</label>
                                    <input id="cron-line" type="text" readonly value="{{ $cronLine }}" data-select-on-click
                                        class="block w-full rounded-md border-slate-300 font-mono text-xs shadow-sm">
                                    <button type="button" data-copy-target="#cron-line"
                                        class="shrink-0 rounded-md bg-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-300">{{ __('Copy') }}</button>
                                </div>
                            </div>

                            <div>
                                <h3 class="text-sm font-semibold text-slate-900">{{ __('Option 2 — cron URL (hosts without crontab)') }}</h3>
                                <p class="mt-1 text-sm text-slate-600">
                                    {{ __('Point a free web-cron service (e.g. cron-job.org) or your host\'s "URL cron" at this address, once a minute. Keep it secret — anyone with it can trigger your tasks.') }}
                                </p>
                                <div class="mt-2 flex items-start gap-2">
                                    <label for="cron-url" class="sr-only">{{ __('Web cron URL') }}</label>
                                    <input id="cron-url" type="text" readonly value="{{ $cronUrl }}" data-select-on-click
                                        class="block w-full rounded-md border-slate-300 font-mono text-xs shadow-sm">
                                    <button type="button" data-copy-target="#cron-url"
                                        class="shrink-0 rounded-md bg-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-300">{{ __('Copy') }}</button>
                                </div>
                                <form method="post" action="{{ route('settings.cron-token') }}" class="mt-3"
                                    data-confirm="{{ __('Regenerate the cron URL? Any pinger using the old one will stop working.') }}">
                                    @csrf
                                    <button type="submit" class="text-sm text-slate-600 underline hover:text-slate-900">
                                        {{ __('Regenerate the cron URL') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            {{-- Read-only invariants --}}
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    <section>
                        <header>
                            <h2 class="text-lg font-medium text-slate-900">
                                {{ __('Info') }}
                            </h2>

                            <p class="mt-1 text-sm text-slate-600">
                                {{ __('Host-specific values that live in .env or config/docket.php.') }}
                            </p>
                        </header>

                        <dl class="mt-6 space-y-3">
                            @foreach ($info as $label => $value)
                                <div class="flex justify-between gap-4 text-sm">
                                    <dt class="text-slate-600">{{ __($label) }}</dt>
                                    <dd class="font-medium text-slate-900 text-right break-all">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
