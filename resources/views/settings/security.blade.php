<x-settings-layout :section="$section">
    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <div class="space-y-8">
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
                    <h2 class="text-lg font-medium text-slate-900">{{ __('Passkeys') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('Sign in with your fingerprint, face, device PIN or security key instead of your password. A passkey does not ask for an authenticator code. Your password keeps working, so you can still sign in if you lose a passkey.') }}</p>
                </header>

                @if ($passkeys->isNotEmpty())
                    <ul class="mt-4 divide-y divide-slate-200 rounded-md border border-slate-200">
                        @foreach ($passkeys as $passkey)
                            <li class="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                                <div>
                                    <span class="font-medium text-slate-900">{{ $passkey->name }}</span>
                                    <span class="ml-2 text-slate-500">
                                        {{ __('added :date', ['date' => $passkey->created_at?->format('j M Y')]) }},
                                        {{ $passkey->last_used_at ? __('last used :when', ['when' => $passkey->last_used_at->diffForHumans()]) : __('never used') }}
                                    </span>
                                </div>
                                <form method="post" action="{{ route('passkey.destroy', $passkey) }}"
                                    data-confirm="{{ __('Remove this passkey? You will not be able to sign in with it again.') }}">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" class="text-slate-500 hover:text-red-700">{{ __('Remove') }}</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if (\App\Support\PasskeySite::supports(config('app.url')))
                    <form method="post" action="{{ route('passkey.store') }}" class="mt-4 flex flex-wrap items-end gap-3" data-passkey-register
                        data-options-url="{{ route('passkey.registration-options') }}" data-confirm-url="{{ route('passkey.confirm-identity') }}">
                        <div class="flex-1">
                            <x-input-label for="passkey_name" :value="__('Passkey name')" />
                            <x-text-input id="passkey_name" name="name" type="text" class="mt-1 block w-full" placeholder="{{ __('e.g. My laptop') }}" required maxlength="100" />
                        </div>
                        <x-primary-button>{{ __('Add passkey') }}</x-primary-button>
                    </form>
                    <p class="mt-2 text-sm text-red-700" role="alert" data-passkey-status></p>
                @else
                    <p class="mt-4 text-sm text-slate-600">{{ __('Passkeys need Docket to be served over HTTPS at a domain name. Set APP_URL to that address.') }}</p>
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
                    <label class="flex w-full items-center gap-2 text-sm">
                        <input type="checkbox" name="read_highlights" value="1" class="rounded border-slate-300">
                        {{ __('Can read highlights (for the Obsidian script)') }}
                    </label>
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
                                        {{ $token->last_used_at ? __('last used :when', ['when' => $token->last_used_at->diffForHumans()]) : __('never used') }}@if (in_array('highlights:read', $token->abilities ?? [], true)), {{ __('can read highlights') }}@endif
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
</x-settings-layout>
