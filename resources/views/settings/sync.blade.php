<x-settings-layout :section="$section">
    @php($notesOn = app(\App\Services\Features::class)->enabled(\App\Enums\Feature::Notes))
    <div>
        <h2 class="text-lg font-medium text-slate-900">{{ __('Send highlights to other apps') }}</h2>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ $notesOn
            ? __('Keep your highlights and notes in the notes app you already use. :app copies new ones there every hour.')
            : __('Keep your highlights in the notes app you already use. :app copies new ones there every hour.') }}</p>
        @unless ($hasHighlights)
            <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ $notesOn
                ? __('You have no highlights or notes yet: select text in any article, or write a note on it.')
                : __('You have no highlights yet: select text in any article to make one.') }}</p>
        @endunless
    </div>

    @foreach ($destinations as $destination)
        <x-connection-card kind="highlights" :connection="$destination" :action="route('highlights.connect', $destination->id())" :connectable="$destination->sends()">
            @if (! $destination->sends())
                <p class="text-sm text-slate-600">{{ $notesOn
                    ? __(':app cannot reach notes on your computer, so a small script there fetches your highlights and notes. It needs an API token with "Can read highlights and notes" ticked, from Settings, Security.')
                    : __(':app cannot reach notes on your computer, so a small script there fetches your highlights. It needs an API token with "Can read highlights" ticked, from Settings, Security.') }}</p>
            @elseif ($destination->connected())
                <div class="space-y-2">
                    <p class="text-sm text-slate-600">{{ $destination->lastResult() === null ? __('Nothing has been sent yet.') : __('Last run, :result', ['result' => $destination->lastResult()]) }}</p>
                    <p class="text-sm text-slate-600">{{ $notesOn
                        ? __(':app only sends: deleting a highlight or clearing a note here leaves the copy there.')
                        : __(':app only sends: deleting a highlight here leaves the copy there.') }}</p>
                    <form method="post" action="{{ route('sync.now') }}">
                        @csrf
                        <x-secondary-button type="submit">{{ __('Sync now') }}</x-secondary-button>
                    </form>
                </div>
            @endif
        </x-connection-card>
    @endforeach
</x-settings-layout>
