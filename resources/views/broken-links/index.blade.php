<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::BrokenLinks" :title="__('Broken links')" :description="__('Docket asks each saved page now and then whether it still answers.')" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section aria-labelledby="broken-title" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="broken-title" class="sr-only">{{ __('Broken links') }}</h2>
                <ul class="divide-y divide-slate-200 text-sm">
                    @forelse ($broken as $item)
                        <li class="flex flex-wrap items-center gap-3 py-3">
                            @include('items.partials.thumbnail')
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('items.show', $item) }}" class="font-medium text-teal-800 underline underline-offset-2">{{ $item->displayTitle() }}</a>
                                <p class="text-slate-500">{{ $item->site_name ?: $item->host() }} · {{ $item->link_error }}</p>
                            </div>
                            <form method="post" action="{{ route('items.check-link', $item) }}">
                                @csrf
                                <button type="submit" class="text-slate-600 underline underline-offset-2">{{ __('Check again') }}</button>
                            </form>
                            <form method="post" action="{{ route('items.destroy', $item) }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="text-red-700 underline underline-offset-2">{{ __('Delete') }}</button>
                            </form>
                        </li>
                    @empty
                        <li class="py-3 text-slate-600">{{ __('No broken links found.') }}</li>
                    @endforelse
                </ul>
                <div class="mt-4">{{ $broken->links() }}</div>
            </section>
        </div>
    </div>
</x-app-layout>
