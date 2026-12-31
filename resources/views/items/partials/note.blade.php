{{-- The reader's own note on this link. --}}
@php($noteErrors = $errors->getBag('note'))
<section id="note" aria-label="{{ __('Note') }}" class="reader-panel mb-6 rounded-lg border p-4 font-sans text-sm wrap-anywhere">
    @if ($item->note !== null)
        <h2 class="font-semibold">{{ __('Note') }}</h2>
        <p class="mt-1 whitespace-pre-line">{{ $item->note }}</p>
        @if ($item->highlights->isEmpty())
            <a href="{{ route('items.highlights.export', $item) }}" data-no-progress class="mt-2 inline-block underline underline-offset-2">{{ __('Download as Markdown') }}</a>
        @endif
    @endif
    <details @class(['mt-3' => $item->note !== null]) @if ($noteErrors->any()) open @endif>
        <summary class="cursor-pointer underline underline-offset-2">{{ $item->note === null ? __('Add a note') : __('Edit note') }}</summary>
        <form method="post" action="{{ route('items.note.update', $item) }}" class="mt-3 space-y-3">
            @csrf
            @method('patch')
            <input type="hidden" name="opened_on" value="{{ $item->noteHash() }}">
            <label for="item-note" class="sr-only">{{ __('Note') }}</label>
            <textarea id="item-note" name="note" rows="5"
                class="block w-full rounded-md border-slate-300 text-slate-900 shadow-sm focus:border-teal-500 focus:ring-teal-500">{{ $noteErrors->any() ? old('note') : $item->note }}</textarea>
            <x-input-error :messages="$noteErrors->get('note')" />
            <x-primary-button>{{ __('Save note') }}</x-primary-button>
        </form>
    </details>
</section>
