{{-- What the list script says after a change, clear of the two round buttons. --}}
<div data-notices class="fixed bottom-[max(1.25rem,env(safe-area-inset-bottom))] left-4 right-24 z-40 sm:right-auto sm:w-80 lg:left-64">
    @foreach ([
        'archive' => [__('Archived.'), __(':count links archived.'), route('items.bulk'), true],
        'delete' => [__('Moved to Trash.'), __(':count links moved to Trash.'), route('trash.restore'), true],
        'error' => [__('That change was not saved. Reload the page and try again.'), '', null, false],
    ] as $kind => [$text, $many, $action, $undo])
        <template data-notice="{{ $kind }}" data-many="{{ $many }}">
            <div role="{{ $undo ? 'status' : 'alert' }}" @class(['flex items-center gap-3 rounded-md border p-3 text-sm shadow-lg', 'border-green-200 bg-green-50 text-green-900' => $undo, 'border-red-200 bg-red-50 text-red-800' => ! $undo])>
                <p class="min-w-0 flex-1" data-notice-text>{{ $text }}</p>
                @if ($undo)
                    <form method="post" action="{{ $action }}">
                        @csrf
                        @if ($kind === 'archive')
                            <input type="hidden" name="action" value="unarchive">
                        @endif
                        <button type="submit" data-undo aria-keyshortcuts="u" class="cursor-pointer font-semibold underline underline-offset-2">{{ __('Undo') }} <span data-key-hint aria-hidden="true" class="font-normal pointer-coarse:hidden">(U)</span></button>
                    </form>
                @endif
                <button type="button" data-notice-close class="cursor-pointer" aria-label="{{ __('Dismiss') }}"><x-icon name="x-mark" class="h-4 w-4" /></button>
            </div>
        </template>
    @endforeach
</div>
