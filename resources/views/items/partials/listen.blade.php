<div x-data="listen" x-show="supported" x-cloak class="mb-6 flex flex-wrap items-center gap-3 font-sans text-sm"
    data-key="{{ route('items.show', $item, false) }}" data-language="{{ $item->language }}"
    data-play-label="{{ __('Listen') }}" data-pause-label="{{ __('Pause') }}">
    <button type="button" @click="toggle()" :disabled="! ready" x-text="playLabel"
        class="reader-action rounded-md border px-3 py-2 font-medium disabled:opacity-50">{{ __('Listen') }}</button>

    <template x-if="open">
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" @click="stop()" class="reader-action rounded-md border px-3 py-2 font-medium">{{ __('Stop') }}</button>
            <label class="flex items-center gap-2">
                <span class="reader-muted">{{ __('Speed') }}</span>
                <select x-model="rate" @change="changed()" class="rounded-md border-slate-300 py-1 text-sm text-slate-900">
                    <template x-for="option in rates" :key="option">
                        <option :value="option" x-text="option + '×'" :selected="option == rate"></option>
                    </template>
                </select>
            </label>
            <label class="flex items-center gap-2">
                <span class="reader-muted">{{ __('Voice') }}</span>
                <select x-model="voice" @change="changed()" class="max-w-56 rounded-md border-slate-300 py-1 text-sm text-slate-900">
                    <template x-for="option in voices" :key="option.id">
                        <option :value="option.id" x-text="option.label" :selected="option.id === voice"></option>
                    </template>
                </select>
            </label>
        </div>
    </template>

    <p x-show="! ready" class="reader-muted">{{ __('This browser has no voices installed on the device, so it cannot read aloud.') }}</p>
    <p x-show="failed" class="reader-muted" role="alert">{{ __('The browser could not read this article aloud. Try another voice.') }}</p>
</div>
