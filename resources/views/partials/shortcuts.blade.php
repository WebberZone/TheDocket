<dialog id="shortcuts-dialog" class="docket-dialog" aria-labelledby="shortcuts-title" data-shortcut-search-url="{{ route('items.search') }}">
    <h2 id="shortcuts-title" class="text-lg font-semibold text-slate-900">{{ __('Keyboard shortcuts') }}</h2>
    <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm text-slate-700">
        @foreach ([
            'j / k' => __('Next or previous link in a list'),
            'o / Enter' => __('Open the link'),
            'e' => __('Archive, or move back to the Inbox'),
            'f' => __('Add to or remove from favorites'),
            't' => __('Add tags'),
            'h' => __('Highlight the selected text in the reader'),
            '# / Delete' => __('Delete'),
            'u' => __('Undo an archive or delete'),
            '/' => __('Search'),
            '?' => __('Show this help'),
            '⌘K / Ctrl+K' => __('Find a page or action'),
            'Esc' => __('Close a panel or dialog'),
        ] as $key => $description)
            <dt><kbd class="rounded border border-slate-300 bg-slate-50 px-1.5 py-0.5 font-mono text-xs">{{ $key }}</kbd></dt>
            <dd>{{ $description }}</dd>
        @endforeach
    </dl>
    <label class="mt-4 flex items-center gap-2 text-sm text-slate-700">
        <x-toggle name="shortcuts" :checked="true" data-shortcuts-toggle />
        {{ __('Use single-key shortcuts in this browser') }}
    </label>
    <div class="mt-6 flex justify-end">
        <button type="button" data-dialog-close class="rounded-md border border-slate-300 px-4 py-2 text-sm">{{ __('Close') }}</button>
    </div>
</dialog>
@include('partials.command-palette')
