<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Email" :title="__('Email capture')" :description="__('Messages waiting for you to choose what to save.')">
            <a href="{{ route('settings.show', 'email-capture') }}" class="mt-1 inline-block text-sm text-teal-800 underline underline-offset-2">{{ __('Email capture settings') }}</a>
        </x-page-header>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <p class="rounded-lg border border-teal-200 bg-teal-50 p-4 text-sm text-teal-900" role="status">{{ session('status') }}</p>
            @endif
            <x-input-error :messages="$errors->all()" />

            @forelse ($captures as $capture)
                <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-medium text-slate-900">{{ $capture->subject !== '' ? $capture->subject : __('(no subject)') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $capture->author ? $capture->author.' · ' : '' }}{{ $capture->sender }} · {{ $capture->created_at?->format('j F Y') }}</p>

                    <form id="capture-{{ $capture->id }}" method="post" action="{{ route('email.save', $capture) }}" class="mt-4 space-y-2 text-sm">
                        @csrf
                        @if ($capture->html !== null)
                            <label class="flex items-start gap-2">
                                <input type="checkbox" name="article" value="1" @checked(count($capture->links ?? []) !== 1) class="mt-0.5 rounded border-slate-300 text-teal-700 focus:ring-teal-500">
                                <span>{{ __('Save the email itself as an article') }}</span>
                            </label>
                        @endif
                        @foreach ($capture->links ?? [] as $position => $link)
                            <label class="flex items-start gap-2">
                                <input type="checkbox" name="links[]" value="{{ $position }}" @checked(count($capture->links) === 1) class="mt-0.5 rounded border-slate-300 text-teal-700 focus:ring-teal-500">
                                <span class="min-w-0">
                                    @if ($link['title'])
                                        <span class="block text-slate-900">{{ $link['title'] }}</span>
                                    @endif
                                    <span class="block break-all text-slate-500">{{ $link['url'] }}</span>
                                </span>
                            </label>
                        @endforeach
                        @if ($capture->html === null && empty($capture->links))
                            <p class="text-slate-600">{{ __('No links were found in this message, so there is nothing to save.') }}</p>
                        @endif
                    </form>

                    <div class="mt-4 flex flex-wrap gap-3">
                        @if ($capture->html !== null || ! empty($capture->links))
                            <x-primary-button form="capture-{{ $capture->id }}">{{ __('Save to Inbox') }}</x-primary-button>
                        @endif
                        <form method="post" action="{{ route('email.dismiss', $capture) }}">
                            @csrf
                            @method('delete')
                            <button type="submit" class="rounded-md border border-slate-300 px-4 py-2 text-sm">{{ __('Dismiss') }}</button>
                        </form>
                    </div>
                </section>
            @empty
                <div class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-slate-500">
                    {{ $ready
                        ? __('No email is waiting. Send a link to :address and it appears here.', ['address' => $inbox->address()])
                        : __('No email is waiting. Set up your address, token and sending address in Email capture settings first.') }}
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
