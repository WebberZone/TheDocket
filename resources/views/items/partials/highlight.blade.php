<li id="highlight-{{ $highlight->id }}" tabindex="-1" class="reader-panel rounded-lg border p-4"
    data-highlight="{{ $highlight->id }}" data-quote="{{ $highlight->quote }}" data-prefix="{{ $highlight->prefix }}" data-suffix="{{ $highlight->suffix }}">
    <blockquote class="whitespace-pre-line border-l-4 border-amber-400 pl-3">{{ $highlight->quote }}</blockquote>
    <p class="reader-muted mt-2 text-xs" data-highlight-detached hidden>{{ __('This passage is no longer in the saved article, or appears more than once. The highlight is kept here.') }}</p>
    @if ($highlight->note !== null)
        <p class="mt-2 whitespace-pre-line" data-highlight-note>{{ $highlight->note }}</p>
    @endif
    <div class="mt-3 flex flex-wrap items-start gap-4">
        <button type="button" class="underline underline-offset-2" data-highlight-jump hidden>{{ __('Show in article') }}</button>
        <details class="min-w-0 flex-1">
            <summary class="reader-muted cursor-pointer">{{ $highlight->note === null ? __('Add a note') : __('Edit note') }}</summary>
            <form method="post" action="{{ route('items.highlights.update', [$item, $highlight]) }}" class="mt-2 space-y-2">
                @csrf
                @method('patch')
                <label for="note-{{ $highlight->id }}" class="sr-only">{{ __('Note') }}</label>
                <textarea id="note-{{ $highlight->id }}" name="note" rows="3" maxlength="{{ \App\Models\Highlight::MAX_NOTE }}" class="block w-full rounded-md border-slate-300 text-slate-900">{{ $highlight->note }}</textarea>
                <button type="submit" class="reader-action rounded-md border px-3 py-1.5">{{ __('Save note') }}</button>
            </form>
        </details>
        <form method="post" action="{{ route('items.highlights.destroy', [$item, $highlight]) }}" data-highlight-delete data-confirm-label="{{ __('Delete highlight') }}" data-confirm="{{ __('Delete this highlight and its note?') }}">
            @csrf
            @method('delete')
            <button type="submit" class="text-red-700 underline underline-offset-2">{{ __('Delete highlight') }}</button>
        </form>
    </div>
</li>
