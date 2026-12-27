<x-settings-layout :section="$section">
    <form method="post" action="{{ route('settings.update') }}" class="mb-6 rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @method('patch')
        <div class="flex items-start justify-between gap-4">
            <div>
                <x-input-label for="assistants_write" :value="__('Let assistants save and organize')" />
                <p class="mt-1 text-sm text-slate-600">{{ __('Off: connected assistants can only search and read. On: only connections individually granted write access can save links, organize them and move them to the Trash. Reconnect to grant write access. A saved page could trick one into doing this, or into sending your notes away in a web address.') }}</p>
            </div>
            <x-toggle name="assistants_write" fallback="0" :checked="(bool) settings('assistants.write')" />
        </div>
        <x-primary-button class="mt-4">{{ __('Save') }}</x-primary-button>
    </form>

    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <p class="text-sm text-slate-600">{{ __('AI apps can search and read your library once you connect them. What they read is sent to their makers.') }}</p>

        @if ($promptUrl = \App\Support\Branding::setupPromptUrl())
            <div class="mt-4">
                <x-input-label for="setup_prompt" :value="__('Setup prompt')" />
                <p class="mt-1 text-sm text-slate-600">{{ __('Paste this into Claude Code, Codex, Cursor or another coding app, and it connects itself. You then sign in to approve it.') }}</p>
                <textarea id="setup_prompt" readonly rows="3" data-select-on-click class="mt-2 block w-full rounded-md border-slate-300 font-mono text-sm shadow-sm">{{ __('Connect my :app library to this app. Follow :guide and use the server address :address', ['guide' => $promptUrl, 'address' => \App\Services\Assistants\AssistantOAuth::resource()]) }}</textarea>
                <x-secondary-button type="button" data-copy-target="#setup_prompt" class="mt-2">{{ __('Copy setup prompt') }}</x-secondary-button>
            </div>
        @endif

        <p class="mt-6 text-sm text-slate-600">{{ __('For Claude, ChatGPT or Gemini on the web, add the server address in their settings.') }}</p>

        <div class="mt-4">
            <x-input-label for="mcp_address" :value="__('Server address')" />
            <x-text-input id="mcp_address" type="text" readonly :value="\App\Services\Assistants\AssistantOAuth::resource()" data-select-on-click class="mt-1 block w-full font-mono text-sm" />
        </div>
        <p class="mt-2 text-sm text-slate-600">{{ __(':app must be reachable from the internet over HTTPS.') }}</p>

        <h2 class="mt-6 text-sm font-semibold text-slate-800">Claude</h2>
        <ol class="mt-1 list-decimal pl-5 text-sm text-slate-600">
            <li>{{ __('Open Customize → Connectors and choose Add custom connector.') }}</li>
            <li>{{ __('Paste the server address.') }}</li>
            <li>{{ __('Choose Connect, then Allow.') }}</li>
        </ol>

        <h2 class="mt-4 text-sm font-semibold text-slate-800">ChatGPT</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('Custom MCP servers are offered on ChatGPT Business, Enterprise and Edu, on the web.') }}</p>
        <ol class="mt-1 list-decimal pl-5 text-sm text-slate-600">
            <li>{{ __('Open Plugins, choose the plus button, then Add custom MCP server.') }}</li>
            <li>{{ __('Paste the server address and connect.') }}</li>
        </ol>

        <h2 class="mt-4 text-sm font-semibold text-slate-800">Gemini</h2>
        <ol class="mt-1 list-decimal pl-5 text-sm text-slate-600">
            <li>{{ __('On a computer, open Connectors in Gemini and choose + Custom.') }}</li>
            <li>{{ __('Paste the server address and sign in.') }}</li>
        </ol>

        <p class="mt-6 text-sm"><a class="font-medium text-teal-800 underline" href="{{ route('settings.show', 'security') }}">{{ __('Disconnect an assistant in Settings → Security') }}</a></p>
    </section>
</x-settings-layout>
