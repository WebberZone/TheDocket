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
    </ul>
    <p class="mt-3 text-sm text-slate-600">{{ __('It can never delete anything for good.') }}</p>
    <p class="mt-3 text-sm text-slate-600">
        {{ $client === 'desktop' ? __('What it reads is sent to the company behind that app.') : __('What it reads is sent to the company that makes it.') }}
        {{ __('Saved pages are other people’s words and could try to mislead the assistant.') }}
    </p>
    <p class="mt-3 text-sm text-slate-600">{{ __('Only allow this if you have just asked it to connect. You can disconnect it at any time in Settings → Security.') }}</p>

    <form method="post" action="{{ route('assistants.approve') }}" class="mt-4 flex flex-wrap justify-end gap-3">
        @csrf
        @foreach ($data as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        @if ($writable)
        <label class="flex w-full items-start gap-2 text-sm text-slate-700">
            <input type="checkbox" name="write" value="1" class="mt-1 rounded border-slate-300">
            <span>
                <span class="font-medium">{{ __('Also allow saving and organizing') }}</span>
                <span class="block text-slate-600">{{ __('Save links, change tags, add to lists, archive, favorite, add notes and move links to the Trash. A saved page could trick the assistant into saving a web address that sends your notes to someone else.') }}</span>
            </span>
        </label>
        @endif
        <x-secondary-button type="submit" name="allow" value="0">{{ __('Cancel') }}</x-secondary-button>
        <x-primary-button name="allow" value="1">{{ __('Allow') }}</x-primary-button>
    </form>
</x-guest-layout>
