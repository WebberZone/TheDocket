<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold leading-tight text-slate-800">{{ __('Feeds') }}</h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Follow RSS and Atom feeds. New entries are saved to your Inbox.') }}</p>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <p class="rounded-lg border border-teal-200 bg-teal-50 p-4 text-sm text-teal-900" role="status">{{ session('status') }}</p>
            @endif
            <x-input-error :messages="$errors->all()" />

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Follow a feed') }}</h2>
                <form method="post" action="{{ route('feeds.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <x-input-label for="url" :value="__('Feed address')" />
                        <x-text-input id="url" name="url" type="url" class="mt-1 block w-full" :value="old('url')" required />
                    </div>
                    <x-primary-button>{{ __('Follow') }}</x-primary-button>
                </form>
                <p class="mt-2 text-sm text-slate-500">{{ __('The five newest entries are saved now.') }}</p>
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
                                    <p class="text-slate-500">{{ __('Last checked :when', ['when' => $feed->last_checked_at->diffForHumans()]) }}</p>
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
                        <input id="opml" name="opml" type="file" accept=".opml,.xml,text/xml,text/x-opml" required class="mt-1 block text-sm">
                    </div>
                    <x-primary-button>{{ __('Import') }}</x-primary-button>
                </form>
                <p class="mt-2 text-sm text-slate-500">{{ __('Importing saves nothing old: only entries published from now on. Folders are not kept.') }}</p>
                <p class="mt-4 text-sm"><a href="{{ route('feeds.export') }}" class="text-teal-700 underline">{{ __('Download your feeds as OPML') }}</a></p>
            </section>
        </div>
    </div>
</x-app-layout>
