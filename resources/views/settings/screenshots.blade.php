<x-settings-layout :section="$section">
    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <div class="max-w-xl">
            <section aria-labelledby="screenshots-heading">
                <header>
                    <h2 id="screenshots-heading" class="text-lg font-medium text-slate-900">{{ __('Screenshot previews') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('Docket uses Cloudflare Browser Run to capture a visual preview. No browser software needs to be installed on your server. The saved page URL is sent to Cloudflare, and the resulting image is stored privately in Docket.') }}</p>
                </header>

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
</x-settings-layout>
