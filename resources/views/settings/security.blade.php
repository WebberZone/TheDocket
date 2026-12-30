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
                                        {{ __('added :date', ['date' => \App\Support\DisplayDate::short($passkey->created_at)]) }},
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
                    <p class="mt-4 text-sm text-slate-600">{{ __('Passkeys need :app to be served over HTTPS at a domain name. Set APP_URL to that address.') }}</p>
                @endif
            </section>

            <section>
                <header>
                    <h2 class="text-lg font-medium text-slate-900">{{ __('Devices & sessions') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('The browsers signed in to :app, and the extensions and assistants connected to it. API tokens are listed separately below.') }}</p>
                </header>

                <form id="revoke-selected" method="post" action="{{ route('sessions.destroy') }}">
                    @csrf
                    @method('delete')
                </form>

                <h3 class="mt-4 text-sm font-semibold text-slate-800">{{ __('Website sessions') }}</h3>
                @if ($sessionsListable)
                    <ul class="mt-2 divide-y divide-slate-200 rounded-md border border-slate-200">
                        @foreach ($webSessions as $webSession)
                            <li class="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                                <label class="flex items-center gap-3">
                                    <input type="checkbox" name="sessions[]" value="{{ $webSession['key'] }}" form="revoke-selected" class="rounded border-slate-300">
                                    <span>
                                        <span class="font-medium text-slate-900">{{ $webSession['label'] }}</span>
                                        @if ($webSession['current'])<span class="ml-1 rounded bg-teal-100 px-1.5 text-xs font-medium text-teal-900">{{ __('This session') }}</span>@endif
                                        <span class="ml-2 text-slate-500">{{ __('last active :when', ['when' => $webSession['active']->diffForHumans()]) }}@if ($webSession['address']), {{ $webSession['address'] }}@endif</span>
                                    </span>
                                </label>
                                <form method="post" action="{{ route('sessions.destroy') }}">
                                    @csrf
                                    @method('delete')
                                    <input type="hidden" name="sessions[]" value="{{ $webSession['key'] }}">
                                    <button type="submit" class="text-slate-500 hover:text-red-700">{{ __('End') }}</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-2 text-sm text-slate-600">{{ __('Website sessions can be listed and ended only when SESSION_DRIVER is set to database.') }}</p>
                @endif

                <h3 class="mt-4 text-sm font-semibold text-slate-800">{{ __('Connected extensions and assistants') }}</h3>
                @if ($extensions->isNotEmpty())
                    @php($expiryEmailAvailable = app(\App\Services\DailyEmail::class)->canSend())
                    <ul class="mt-2 divide-y divide-slate-200 rounded-md border border-slate-200">
                        @foreach ($extensions as $extension)
                            <li class="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                                <label class="flex items-center gap-3">
                                    <input type="checkbox" name="extensions[]" value="{{ $extension->id }}" form="revoke-selected" class="rounded border-slate-300">
                                    <span>
                                        <span class="font-medium text-slate-900">{{ $extension->name }}</span>
                                        <span class="ml-2 text-slate-500">{{ array_key_exists($extension->client, \App\Services\ExtensionPairing::ASSISTANTS) ? (app(\App\Services\Assistants\OrganizingTools::class)->granted(auth()->user(), $extension) ? __('AI assistant, can read, save and organize') : __('AI assistant, can read your library')) : __(':browser extension', ['browser' => \App\Services\ExtensionPairing::CLIENTS[$extension->client] ?? $extension->client]) }}, {{ $extension->last_used_at ? __('last active :when', ['when' => $extension->last_used_at->diffForHumans()]) : __('never used') }}</span>
                                        @if (array_key_exists($extension->client, \App\Services\ExtensionPairing::ASSISTANTS))
                                            <span class="block text-slate-500">
                                                @if (in_array(\App\Services\ExtensionPairing::LIBRARY_WRITE, $extension->abilities ?? [], true) && ! app(\App\Services\Assistants\OrganizingTools::class)->offered(auth()->user()))
                                                    {{ __('Write permission paused.') }}
                                                @endif
                                                @php($expiry = $extension->assistant_resource ? ($extension->connection_expires_at ? \Illuminate\Support\Carbon::parse($extension->connection_expires_at) : null) : $extension->expires_at)
                                                {{ $expiry ? ($expiry->isPast() ? __('Expired :when', ['when' => \App\Support\DisplayDate::time($expiry)]) : __('Expires :when', ['when' => \App\Support\DisplayDate::time($expiry)])) : __('No expiry') }}
                                                @if ($expiry)
                                                    <span class="block">
                                                        @if (! $extension->assistant_expiry_notice)
                                                            {{ __('Expiry email not requested.') }}
                                                        @elseif ($extension->assistant_expiry_noticed_at)
                                                            {{ __('Expiry notice processed.') }}
                                                        @elseif (! $expiryEmailAvailable)
                                                            {{ __('Expiry email unavailable.') }}
                                                        @else
                                                            {{ __('Expiry email requested.') }}
                                                        @endif
                                                    </span>
                                                @endif
                                            </span>
                                        @endif
                                    </span>
                                </label>
                                <form method="post" action="{{ route('sessions.destroy') }}">
                                    @csrf
                                    @method('delete')
                                    <input type="hidden" name="extensions[]" value="{{ $extension->id }}">
                                    <button type="submit" class="text-slate-500 hover:text-red-700">{{ __('Disconnect') }}</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-2 text-sm text-slate-600">{{ __('Nothing is connected.') }}</p>
                @endif

                <div class="mt-4 flex flex-wrap gap-3">
                    <x-secondary-button type="submit" form="revoke-selected">{{ __('End selected') }}</x-secondary-button>
                    @if ($sessionsListable)
                        <form method="post" action="{{ route('sessions.destroy-all') }}" data-confirm="{{ __('Sign out everywhere? Every browser, including this one, is signed out and every extension and assistant is disconnected. API tokens keep working.') }}">
                            @csrf
                            @method('delete')
                            <x-danger-button>{{ __('Sign out everywhere') }}</x-danger-button>
                        </form>
                    @endif
                </div>
            </section>

            <section>
                <header>
                    <h2 class="text-lg font-medium text-slate-900">{{ __('Sign-in history') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('The last 50 sign-ins to :app, and wrong passwords or codes, from the past 30 days. Change your password if you do not recognize one.') }}</p>
                </header>

                @if ($signIns->isNotEmpty())
                    <ul class="mt-4 max-h-80 divide-y divide-slate-200 overflow-y-auto rounded-md border border-slate-200" tabindex="0" aria-label="{{ __('Sign-in history') }}">
                        @foreach ($signIns as $signIn)
                            <li class="px-4 py-2 text-sm">
                                @if ($signIn->succeeded)
                                    <span class="font-medium text-slate-900">{{ match ($signIn->method) { 'passkey' => __('Signed in with a passkey'), 'two-factor' => __('Signed in with password and code'), 'remembered' => __('Signed back in by Remember me'), default => __('Signed in with password') } }}</span>
                                @else
                                    <span class="font-medium text-red-700">{{ $signIn->method === 'two-factor' ? __('Wrong code') : __('Wrong password') }}</span>
                                @endif
                                <span class="block text-slate-500">{{ \App\Support\DisplayDate::time($signIn->created_at) }} · {{ $signIn->ip_address }} · {{ app(\App\Services\DeviceSessions::class)->describe((string) $signIn->user_agent) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-2 text-sm text-slate-600">{{ __('Nothing yet. It starts with your next sign-in.') }}</p>
                @endif
            </section>

            <section>
                <header>
                    <h2 class="text-lg font-medium text-slate-900">{{ __('API tokens') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ __('Create revocable tokens for scripts and integrations that send links to the :app API. The iPhone Shortcut uses your signed-in session and does not need a token.') }}
                    </p>
                    <p class="mt-2 text-sm"><a class="font-medium text-teal-800 underline" href="{{ route('capture.index') }}">{{ __('Set up a way to save links') }}</a></p>
                </header>

                @if ($plainToken)
                    <div class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-4">
                        <p class="text-sm font-medium text-amber-900">{{ __('Your new token. Copy it now: it will not be shown again.') }}</p>
                        <label for="new-api-token" class="sr-only">{{ __('New API token') }}</label>
                        <div class="mt-2 flex items-center gap-2">
                            <input id="new-api-token" type="text" readonly value="{{ $plainToken }}" data-select-on-click
                                class="block w-full min-w-0 rounded-md border-amber-300 bg-white font-mono text-sm shadow-sm">
                            <button type="button" data-copy-target="#new-api-token" data-copy-feedback="#new-api-token-copy-feedback"
                                aria-label="{{ __('Copy API token') }}"
                                class="shrink-0 cursor-pointer rounded-md border border-amber-300 bg-white p-2 text-amber-900 hover:bg-amber-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-700">
                                <x-icon name="clipboard-document" class="h-5 w-5" />
                            </button>
                        </div>
                        <p id="new-api-token-copy-feedback" class="mt-2 text-sm text-amber-900" role="status"></p>
                    </div>
                @endif

                <form method="post" action="{{ route('tokens.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="flex-1">
                        <x-input-label for="token_name" :value="__('Token name')" />
                        <x-text-input id="token_name" name="name" type="text" class="mt-1 block w-full"
                            placeholder="{{ __('e.g. Research script') }}" required maxlength="100" />
                    </div>
                    @if (app(\App\Services\Features::class)->enabled(\App\Enums\Feature::HighlightSync))
                    <label class="flex w-full items-center gap-2 text-sm">
                        <input type="checkbox" name="read_highlights" value="1" class="rounded border-slate-300">
                        {{ app(\App\Services\Features::class)->enabled(\App\Enums\Feature::Notes)
                            ? __('Can read highlights and notes (for the Obsidian script)')
                            : __('Can read highlights (for the Obsidian script)') }}
                    </label>
                    @endif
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
                                        {{ __('created :date', ['date' => \App\Support\DisplayDate::short($token->created_at)]) }},
                                        {{ $token->last_used_at ? __('last used :when', ['when' => $token->last_used_at->diffForHumans()]) : __('never used') }}@if (in_array('highlights:read', $token->abilities ?? [], true)), {{ app(\App\Services\Features::class)->enabled(\App\Enums\Feature::Notes) ? __('can read highlights and notes') : __('can read highlights') }}@endif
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
