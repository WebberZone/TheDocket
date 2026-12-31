<section id="highlights" aria-labelledby="highlights-title" class="reader-border mt-16 border-t pt-6 font-sans text-sm"
    data-highlights data-highlights-url="{{ route('items.highlights.store', $item) }}" @if ($item->highlights->isEmpty()) hidden @endif>
    <h2 id="highlights-title" class="text-lg font-semibold">{{ __('Highlights') }}</h2>
    <a href="{{ route('items.highlights.export', $item) }}" data-no-progress class="mt-1 inline-block underline underline-offset-2">{{ __('Download as Markdown') }}</a>
    <ul class="mt-4 space-y-4" data-highlight-list>
        @foreach ($item->highlights as $highlight)
            @include('items.partials.highlight')
        @endforeach
    </ul>
</section>

@if ($item->hasArticle())
    <div class="reader-panel fixed inset-x-4 bottom-4 z-40 mx-auto flex max-w-sm flex-wrap items-center justify-center gap-2 rounded-lg border p-3 font-sans text-sm shadow-lg"
        role="group" aria-label="{{ __('Selected text') }}" data-highlight-toolbar hidden>
        <button type="button" class="reader-action rounded-md border px-3 py-2 font-medium" data-highlight-add>{{ __('Highlight') }}</button>
        <button type="button" class="reader-action rounded-md border px-3 py-2 font-medium" data-highlight-add="note">{{ __('Highlight with note') }}</button>
        <p class="basis-full text-center" role="alert" data-highlight-error hidden></p>
    </div>

    <dialog class="docket-dialog" aria-labelledby="highlight-note-title" data-highlight-dialog>
        <form method="dialog">
            <h2 id="highlight-note-title" class="text-lg font-semibold text-slate-900">{{ __('Add a note') }}</h2>
            <label for="highlight-note" class="sr-only">{{ __('Note') }}</label>
            <textarea id="highlight-note" rows="4" maxlength="{{ \App\Models\Highlight::MAX_NOTE }}" class="mt-3 block w-full rounded-md border-slate-300 text-slate-900"></textarea>
            <div class="mt-4 flex justify-end gap-3">
                <button type="submit" value="cancel" class="rounded-md border border-slate-300 px-4 py-2 text-sm text-slate-900">{{ __('Cancel') }}</button>
                <x-primary-button value="save">{{ __('Save highlight') }}</x-primary-button>
            </div>
        </form>
    </dialog>
@endif
