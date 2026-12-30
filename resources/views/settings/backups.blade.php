<x-settings-layout :section="$section">
    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <div>
            <section aria-labelledby="backups-heading">
                <header>
                    <h2 id="backups-heading" class="text-lg font-medium text-slate-900">{{ __('Off-site backups') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ __('Store verified backups in an S3-compatible bucket, such as Cloudflare R2 or Backblaze B2. :app includes the SQLite database and saved article images.') }}</p>
                </header>

                @if ($backupSettings['configured'])
                    <p class="mt-4 rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ __('Backup destination is configured. Save settings, then run a backup from Tools to verify the connection.') }}</p>
                @else
                    <p class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">{{ __('Off-site backups are not configured. Add your bucket details to enable scheduled backups.') }}</p>
                @endif

                @if (! \App\Http\Middleware\RequirePassword::recentlyConfirmed())
                    <x-password-first :section="$section" class="mt-4" />
                @else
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
                                <input type="checkbox" name="remove_archive_password" value="1" class="rounded border-slate-300 shadow-sm focus:ring-teal-500">
                                {{ __('Remove the saved archive password') }}
                            </label>
                        @endif
                        <x-input-error class="mt-2" :messages="$errors->get('archive_password')" />
                    </div>
                    <fieldset>
                        <legend class="block text-sm font-medium text-slate-700">{{ __('When to back up') }}</legend>
                        <div class="mt-1 flex flex-wrap items-center gap-3">
                            <label for="backup_day" class="sr-only">{{ __('Day') }}</label>
                            <select id="backup_day" name="day" class="rounded-md border-slate-300 text-sm">
                                <option value="daily" @selected((string) old('day', $backupSettings['day'] ?? 'daily') === 'daily')>{{ __('Every day') }}</option>
                                @foreach ([__('Every Sunday'), __('Every Monday'), __('Every Tuesday'), __('Every Wednesday'), __('Every Thursday'), __('Every Friday'), __('Every Saturday')] as $day => $label)
                                    <option value="{{ $day }}" @selected((string) old('day', $backupSettings['day'] ?? 'daily') === (string) $day)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <label for="backup_hour" class="text-sm text-slate-600">{{ __('at') }}</label>
                            <select id="backup_hour" name="hour" class="rounded-md border-slate-300 text-sm">
                                @foreach (range(0, 23) as $hour)
                                    <option value="{{ $hour }}" @selected((int) old('hour', $backupSettings['hour']) === $hour)>{{ sprintf('%02d:00', $hour) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <p class="mt-1 text-sm text-slate-500">{{ __('Time in :zone.', ['zone' => \App\Support\DisplayDate::zone()]) }}</p>
                        <x-input-error class="mt-2" :messages="[...$errors->get('day'), ...$errors->get('hour')]" />
                    </fieldset>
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
                @endif
            </section>
        </div>
    </div>
</x-settings-layout>
