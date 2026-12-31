<dialog id="command-palette" class="docket-dialog docket-command" aria-label="{{ __('Command palette') }}"
    data-commands-url="{{ route('commands', [], false) }}" data-search-url="{{ route('items.search', [], false) }}"
    data-search-label="{{ __('Search for “:query”') }}" data-link-group="{{ __('This link') }}">
    <input type="text" role="combobox" aria-expanded="true" aria-controls="command-results" aria-autocomplete="list" autocomplete="off" spellcheck="false" enterkeyhint="go"
        aria-label="{{ __('Type a page or action') }}" placeholder="{{ __('Type a page or action') }}"
        class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
    <div id="command-results" role="listbox" aria-label="{{ __('Results') }}" class="mt-2 max-h-[50vh] overflow-y-auto"></div>
    <p data-command-error hidden role="alert" class="mt-2 text-sm text-red-700">{{ __('The list of pages could not be loaded. Reload the page and try again.') }}</p>
</dialog>
