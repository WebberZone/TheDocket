<x-guest-layout>
    <h1 class="text-xl font-semibold text-slate-900">{{ __('Connect an AI assistant') }}</h1>
    <p class="mt-3 text-sm text-slate-600">
        @if ($client === 'desktop')
            {{ __('A coding app, such as Cursor or VS Code, is asking to read your :app library.') }}
        @else
            {{ __(':assistant is asking to read your :app library.', ['assistant' => \App\Services\ExtensionPairing::ASSISTANTS[$client]]) }}
        @endif
    </p>
    <p class="mt-3 text-sm font-medium text-slate-800">{{ __('It will be able to:') }}</p>
    <ul class="mt-1 list-disc pl-5 text-sm text-slate-600">
        <li>{{ __('Search your library.') }}</li>
        <li>{{ __('Read articles, notes, highlights, tags and lists.') }}</li>
        @if ($writable)
            <li>{{ __('If you also grant write access, save links, change tags, add to lists, archive, favorite, add notes and move links to the Trash.') }}</li>
        @endif
    </ul>
    <p class="mt-3 text-sm text-slate-600">
        @if ($writable)
            {{ __('Write access is optional. A saved page could trick an assistant into saving a web address that sends your notes to someone else.') }}
        @else
            {{ __('This connection can only read. To grant write access later, enable saving and organizing and reconnect.') }}
        @endif
    </p>
    <p class="mt-3 text-sm text-slate-600">{{ __('It can never delete anything for good.') }}</p>
    <p class="mt-3 text-sm text-slate-600">
        {{ $client === 'desktop' ? __('What it reads is sent to the company behind that app.') : __('What it reads is sent to the company that makes it.') }}
        {{ __('Saved pages are other people’s words and could try to mislead the assistant.') }}
    </p>
    <p class="mt-3 text-sm text-slate-600">{{ __('Only allow this if you have just asked it to connect. You can disconnect it at any time in Settings → Security.') }}</p>

    <form method="post" action="{{ route('assistants.approve') }}" class="mt-4 space-y-4">
        @csrf
        @foreach ($data as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        @if ($writable)
            <label class="flex items-start gap-2 text-sm text-slate-700">
                <input type="checkbox" name="write" value="1" class="mt-1 rounded border-slate-300">
                <span>{{ __('Also allow this connection to save and organize links') }}</span>
            </label>
        @endif
        <div>
            <x-input-label for="duration" :value="__('Connection expires')" />
            <select id="duration" name="duration" class="mt-1 block w-full rounded-md border-slate-300 text-sm shadow-sm">
                @foreach (\App\Services\ExtensionPairing::CONNECTION_DURATIONS as $days)
                    <option value="{{ $days }}">{{ $days === 0 ? __('Never (until disconnected)') : __('In :days days', ['days' => $days]) }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-sm text-slate-600">{{ __('After expiry, connect again to use this assistant. You can disconnect it at any time.') }}</p>
            @if ($expiryEmailAvailable)
                <label class="mt-2 flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="expiry_notice" value="1" class="mt-1 rounded border-slate-300">
                    <span>{{ __('Email me once when a connection with an expiry date is due to expire. If the daily email has already gone out, it may arrive after expiry.') }}</span>
                </label>
            @else
                <p class="mt-2 text-sm text-slate-600">{{ __('Expiry emails are unavailable. You can see the expiry date in Settings → Security.') }}</p>
            @endif
        </div>
        <div class="flex flex-wrap justify-end gap-3">
        <x-secondary-button type="submit" name="allow" value="0">{{ __('Cancel') }}</x-secondary-button>
        <x-primary-button name="allow" value="1">{{ __('Allow') }}</x-primary-button>
        </div>
    </form>
</x-guest-layout>
