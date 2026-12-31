<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Feeds" :title="__('Feeds')" :description="__('For reading later, not a full feed reader: new entries are saved to your Inbox.')" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-input-error :messages="$errors->all()" />

            <section class="grid gap-4 rounded-lg border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-3" aria-label="{{ __('Feed limits') }}">
                @foreach ($usage as $label => [$used, $limit])
                    <div class="text-sm">
                        <p class="flex justify-between gap-2"><span class="font-medium text-slate-900">{{ __($label) }}</span><span class="text-slate-600">{{ $limit === null ? $used : __(':used of :limit', ['used' => $used, 'limit' => $limit]) }}</span></p>
                        @if ($limit !== null)
                            <progress class="mt-1 block h-2 w-full appearance-none overflow-hidden rounded-full border-0 bg-slate-200 [&::-moz-progress-bar]:bg-teal-700 [&::-webkit-progress-bar]:bg-slate-200 [&::-webkit-progress-value]:bg-teal-700" max="{{ max(1, $limit) }}" value="{{ min($used, max(1, $limit)) }}" aria-label="{{ __($label) }}"></progress>
                            @if ($used >= $limit)
                                <p class="text-amber-800">{{ __('Limit reached.') }}</p>
                            @elseif ($used >= $limit * 0.8)
                                <p class="text-amber-800">{{ __('Close to the limit.') }}</p>
                            @endif
                        @endif
                    </div>
                @endforeach
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Follow a feed') }}</h2>
                <form method="post" action="{{ route('feeds.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="w-full min-w-0 sm:w-auto sm:flex-1">
                        <x-input-label for="url" :value="__('Feed address')" />
                        <x-text-input id="url" name="url" type="url" class="mt-1 block w-full" :value="old('url')" required />
                    </div>
                    <div>
                        <x-input-label for="backlog" :value="__('Existing entries to save')" />
                        <x-text-input id="backlog" name="backlog" type="number" min="0" :max="$maxBacklog" class="mt-1 block w-40" :value="old('backlog', 0)" />
                    </div>
                    <x-primary-button>{{ __('Follow') }}</x-primary-button>
                </form>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Your feeds') }}</h2>
                <ul class="mt-4 divide-y divide-slate-100">
                    @forelse ($feeds as $feed)
                        <li class="flex flex-wrap items-start justify-between gap-3 py-3 text-sm">
                            <div class="min-w-0">
                                <p class="font-medium text-slate-900">{{ $feed->title ?? __('Not checked yet') }}</p>
                                <p class="break-all text-slate-500">{{ $feed->url }}</p>
                                @if ($feed->last_checked_at)
                                    <p class="text-slate-500">{{ __('Last checked :when', ['when' => $feed->last_checked_at->diffForHumans()]) }} · {{ __(':saved saved, :skipped skipped', ['saved' => $feed->saved, 'skipped' => $feed->skipped]) }}</p>
                                @endif
                                @if ($feed->last_error)
                                    <p class="text-red-700">{{ $feed->last_error }}</p>
                                @endif
                            </div>
                            <form method="post" action="{{ route('feeds.destroy', $feed) }}" data-confirm="{{ __('Stop following this feed? Links it saved stay in your library.') }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="rounded-md border border-slate-300 bg-white px-3 py-1.5">{{ __('Unfollow') }}</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-600">{{ __('You do not follow any feeds yet.') }}</li>
                    @endforelse
                </ul>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Move your subscriptions') }}</h2>
                <form method="post" action="{{ route('feeds.import') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <x-input-label for="opml" :value="__('OPML file')" />
                        <input id="opml" name="opml" type="file" accept=".opml,.xml,text/xml,text/x-opml" required class="mt-1 block w-full text-sm text-slate-700 file:mr-4 file:rounded-md file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-medium hover:file:bg-slate-200">
                    </div>
                    <x-primary-button>{{ __('Import') }}</x-primary-button>
                </form>
                <p class="mt-2 text-sm text-slate-500">{{ __('The feeds are added. Articles they published before today are not saved, and folders in the file are ignored.') }}</p>
                <p class="mt-4 text-sm"><a href="{{ route('feeds.export') }}" data-no-progress class="text-teal-700 underline">{{ __('Download your feeds as OPML') }}</a></p>
            </section>
        </div>
    </div>
</x-app-layout>
