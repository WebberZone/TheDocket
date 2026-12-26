<x-settings-layout :section="$section">
    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <p class="text-sm text-slate-600">{{ __('Claude and ChatGPT can search and read your library once you connect them. They cannot change it. What they read is sent to their makers.') }}</p>

        <div class="mt-4">
            <x-input-label for="mcp_address" :value="__('Server address')" />
            <x-text-input id="mcp_address" type="text" readonly :value="\App\Services\Assistants\AssistantOAuth::resource()" data-select-on-click class="mt-1 block w-full font-mono text-sm" />
        </div>
        <p class="mt-2 text-sm text-slate-600">{{ __(':app must be reachable from the internet over HTTPS.') }}</p>

        <h2 class="mt-6 text-sm font-semibold text-slate-800">Claude</h2>
        <ol class="mt-1 list-decimal pl-5 text-sm text-slate-600">
            <li>{{ __('Open Settings → Connectors and choose Add custom connector.') }}</li>
            <li>{{ __('Paste the server address.') }}</li>
            <li>{{ __('Choose Connect, then Allow.') }}</li>
        </ol>

        <h2 class="mt-4 text-sm font-semibold text-slate-800">ChatGPT</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('Custom MCP servers are offered on ChatGPT Business, Enterprise and Edu, on the web.') }}</p>
        <ol class="mt-1 list-decimal pl-5 text-sm text-slate-600">
            <li>{{ __('Open Plugins, choose the plus button, then Add custom MCP server.') }}</li>
            <li>{{ __('Paste the server address and connect.') }}</li>
        </ol>

        <p class="mt-6 text-sm"><a class="font-medium text-teal-800 underline" href="{{ route('settings.show', 'security') }}">{{ __('Disconnect an assistant in Settings → Security') }}</a></p>
    </section>
</x-settings-layout>
