<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-semibold leading-tight text-slate-800">{{ __('Manage saved images') }}</h1>
                <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ $item->displayTitle() }}</p>
            </div>
            <a href="{{ route('items.show', $item) }}" class="text-sm font-medium text-teal-800 underline underline-offset-2">{{ __('Back to article') }}</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-semibold text-slate-900">{{ __('Saved image storage') }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ number_format($totalBytes / 1024, 1) }} KB total, including generated thumbnails.</p>
                    </div>
                    @if ($images !== [])
                        <form method="post" action="{{ route('items.images.destroy', $item) }}" data-confirm="{{ __('Remove every saved image for this article? The article text will stay.') }}">
                            @csrf
                            @method('delete')
                            <button type="submit" class="rounded-md bg-red-700 px-3 py-2 text-sm font-semibold text-white hover:bg-red-800">{{ __('Remove all images') }}</button>
                        </form>
                    @endif
                </div>
                <p class="mt-3 text-sm text-slate-600">{{ __('Removing images keeps the saved article and its text. Refreshing the article or capturing another screenshot may save images again.') }}</p>
            </section>

            @if ($images === [])
                <div class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-slate-600">
                    <h2 class="font-semibold text-slate-900">{{ __('No saved images') }}</h2>
                    <p class="mt-2 text-sm">{{ __('This article has no stored images. Refresh it or capture a screenshot to save images again.') }}</p>
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($images as $image)
                        <article class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                            <img loading="lazy" src="{{ $image['preview'] }}" alt="{{ __('Saved image :number', ['number' => $loop->iteration]) }}" class="h-40 w-full bg-slate-100 object-cover">
                            <div class="space-y-3 p-4">
                                <div>
                                    <p class="font-medium text-slate-900">{{ implode(', ', $image['roles']) }}</p>
                                    <p class="mt-1 text-sm text-slate-600">{{ number_format($image['size'] / 1024, 1) }} KB</p>
                                </div>
                                <form method="post" action="{{ route('items.image.destroy', ['item' => $item, 'filename' => $image['filename']]) }}"
                                    data-confirm="{{ __('Remove this image from the saved article?') }}">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" aria-label="{{ __('Remove image :number', ['number' => $loop->iteration]) }}" class="text-sm font-medium text-red-700 underline underline-offset-2">{{ __('Remove image') }}</button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
