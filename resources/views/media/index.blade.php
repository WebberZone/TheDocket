<x-app-layout>
    @php
        $optimizing = $optimization['running'] ?? false;
        $view = request('view', 'grid') === 'list' ? 'list' : 'grid';
        $role = request('role') ?? '';
        $sort = request('sort', 'newest');
        $q = request('q') ?? '';
        $formatBytes = static function (int $bytes): string {
            $units = ['B', 'KB', 'MB', 'GB', 'TB'];
            $power = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;

            return number_format($bytes / (1024 ** $power), $power === 0 ? 0 : 1).' '.$units[$power];
        };
        $roleLabels = [
            'featured' => __('Featured image'),
            'inline' => __('Inline image'),
            'screenshot' => __('Screenshot'),
            'unused' => __('Unused'),
        ];
    @endphp

    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <x-page-header :area="\App\Enums\Area::Media" :title="__('Media library')" :description="__('Browse and manage the images and PDFs saved with your articles.')" />
            <a href="{{ route('items.index') }}" class="text-sm font-medium text-teal-800 underline underline-offset-2">{{ __('Back to your reading list') }}</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section aria-label="{{ __('Media storage summary') }}" class="grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">{{ __('Saved images') }}</p>
                    <p class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{{ number_format($totalImages) }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ __('Across all saved articles') }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">{{ __('Storage used') }}</p>
                    <p class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{{ $formatBytes($totalBytes) }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ __('Includes generated thumbnails') }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-sm font-medium text-slate-500">{{ __('Thumbnail storage') }}</p>
                    <p class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{{ $formatBytes($thumbnailBytes) }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ __('Used for faster previews') }}</p>
                </div>
            </section>

            @include('media.optimisation')

            @include('media.pdfs')

            <section aria-label="{{ __('Filter media') }}" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <form method="get" action="{{ route('media.index') }}" class="flex flex-col gap-4">
                    <input type="hidden" name="view" value="{{ $view }}">
                    <div class="flex flex-col gap-3 xl:flex-row xl:items-end">
                        <div class="min-w-0 flex-1">
                            <label for="media-q" class="mb-1 block text-sm font-medium text-slate-700">{{ __('Search articles') }}</label>
                            <input id="media-q" name="q" type="search" maxlength="255" value="{{ $q }}" placeholder="{{ __('Search by article title') }}"
                                class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-600 focus:ring-teal-600">
                        </div>
                        <div class="grid min-w-0 grid-cols-2 gap-3 sm:grid-cols-3 lg:flex">
                            <div>
                                <label for="media-role" class="mb-1 block text-sm font-medium text-slate-700">{{ __('Image role') }}</label>
                                <select id="media-role" name="role" data-autosubmit class="w-full rounded-md border-slate-300 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-teal-600">
                                    <option value="">{{ __('All roles') }}</option>
                                    @foreach ($roleLabels as $value => $label)
                                        <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="media-sort" class="mb-1 block text-sm font-medium text-slate-700">{{ __('Sort by') }}</label>
                                <select id="media-sort" name="sort" data-autosubmit class="w-full rounded-md border-slate-300 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-teal-600">
                                    <option value="newest" @selected($sort === 'newest')>{{ __('Newest') }}</option>
                                    <option value="largest" @selected($sort === 'largest')>{{ __('Largest') }}</option>
                                    <option value="oldest" @selected($sort === 'oldest')>{{ __('Oldest') }}</option>
                                </select>
                            </div>
                            <div class="col-span-2 sm:col-span-1">
                                <span class="mb-1 block text-sm font-medium text-slate-700">{{ __('Display') }}</span>
                                <x-layout-toggle name="view" :layout="$view" :label="__('Media display')" />
                            </div>
                        </div>
                        <button type="submit" class="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700">{{ __('Search') }}</button>
                    </div>
                </form>
            </section>

            @if ($images->isEmpty())
                <div class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-500">
                        <x-icon name="photo" class="h-6 w-6" />
                    </div>
                    <h2 class="mt-4 font-semibold text-slate-900">{{ $q !== '' || $role !== '' ? __('No images match these filters') : __('Your media library is empty') }}</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm text-slate-600">{{ $q !== '' || $role !== '' ? __('Try a different title or role, or clear the filters.') : __('Images saved with articles will appear here, where you can review their roles and storage use.') }}</p>
                    @if ($q !== '' || $role !== '')
                        <a href="{{ route('media.index') }}" class="mt-4 inline-flex text-sm font-semibold text-teal-800 underline underline-offset-2">{{ __('Clear filters') }}</a>
                    @endif
                </div>
            @else
                <div x-data="bulkSelection" data-ids="{{ $images->pluck('id')->toJson() }}" class="space-y-3">
                    <form id="media-bulk-remove" method="post" action="{{ route('media.destroy') }}"
                        data-confirm="{{ __('Remove the selected images? The saved articles will remain.') }}"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                        @csrf
                        <div class="flex items-center gap-3">
                            <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-slate-700">
                                <input type="checkbox" x-bind:checked="all" @change="toggleAll()"
                                    aria-label="{{ __('Select all images on this page') }}" class="rounded border-slate-300 focus:ring-teal-600">
                                {{ __('Select all on this page') }}
                            </label>
                            <span class="text-sm text-slate-500" aria-live="polite" x-text="countLabel"></span>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="button" x-show="count" x-cloak @click="clear()" class="text-sm font-medium text-slate-600 underline underline-offset-2">{{ __('Clear selection') }}</button>
                            @if ($canOptimize && ! $optimizing)
                                <button type="submit" formaction="{{ route('media.optimize') }}" disabled x-bind:disabled="!count"
                                    data-confirm="{{ __('Optimize selected article images? Smaller WebP files will permanently replace eligible originals.') }}"
                                    class="rounded-md bg-teal-700 px-3 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:opacity-40">{{ __('Optimize selected') }}</button>
                            @endif
                            <button type="submit" disabled x-bind:disabled="!count" class="rounded-md bg-red-700 px-3 py-2 text-sm font-semibold text-white hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-40">{{ __('Remove selected') }}</button>
                        </div>
                    </form>

                    <ul class="{{ $view === 'grid' ? 'grid gap-4 sm:grid-cols-2 xl:grid-cols-4' : 'divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white' }}">
                        @foreach ($images as $image)
                            @php
                                $grid = $view === 'grid';
                                $number = $images->firstItem() + $loop->index;
                                $date = \Illuminate\Support\Carbon::createFromTimestamp($image->saved_at, config('app.timezone'));
                            @endphp
                            <li class="{{ $grid ? 'flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm' : 'flex flex-wrap items-center gap-4 p-4' }}">
                                <div class="{{ $grid ? 'relative' : 'flex shrink-0 items-center gap-3' }}">
                                    <label class="{{ $grid ? 'absolute left-2 top-2 flex rounded-md bg-white/95 p-2 shadow-sm' : 'flex py-2' }}">
                                        <input type="checkbox" name="ids[]" x-model="selected" value="{{ $image->id }}" form="media-bulk-remove"
                                            aria-label="{{ __('Select image :number from :title', ['number' => $number, 'title' => $image->title]) }}"
                                            class="rounded border-slate-300 focus:ring-teal-600">
                                    </label>
                                    <a href="{{ $image->original }}" target="_blank" rel="noopener" class="block bg-slate-100 {{ $grid ? 'text-teal-800 hover:underline' : '' }} focus-visible:outline-2 focus-visible:outline-teal-700"
                                        aria-label="{{ __('Open image :number from :title in a new tab', ['number' => $number, 'title' => $image->title]) }}">
                                        <img src="{{ $image->preview }}" loading="lazy" decoding="async" alt=""
                                            class="{{ $grid ? 'aspect-[7/5] w-full object-contain' : 'h-16 w-20 rounded-md object-contain sm:h-20 sm:w-28' }}">
                                        @if ($grid)
                                            <span class="flex items-center justify-center gap-1.5 bg-teal-50 px-2 py-2 text-sm font-semibold">
                                                {{ __('Open image in new tab') }}
                                                <x-icon name="arrow-top-right-on-square" class="h-4 w-4" />
                                            </span>
                                        @endif
                                    </a>
                                </div>
                                <div class="min-w-0 flex-1 {{ $grid ? 'p-4 pb-2' : 'basis-32' }}">
                                    <p class="mb-1 text-xs font-medium text-teal-800">{{ implode(' · ', $image->roles) }}</p>
                                    @unless ($grid)
                                        <a href="{{ route('items.show', $image->item_id) }}" class="line-clamp-2 break-words text-sm font-semibold text-slate-900 hover:underline">{{ $image->title }}</a>
                                    @endunless
                                    <p class="mt-1 text-xs text-slate-600">
                                        {{ strtoupper(pathinfo($image->filename, PATHINFO_EXTENSION)) }} · {{ $formatBytes($image->bytes) }} ·
                                        <time datetime="{{ $date->toDateString() }}">{{ \App\Support\DisplayDate::short($date) }}</time>
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center text-sm {{ $grid ? 'gap-4 px-4 pb-2' : 'w-full justify-between gap-2 sm:w-auto' }}">
                                    @unless ($grid)
                                        <a class="text-teal-800 underline underline-offset-2" href="{{ route('items.images', $image->item_id) }}">{{ __('Manage images') }}</a>
                                    @endunless
                                    @if ($canOptimize && ! $optimizing && ! $image->is_screenshot && ($image->is_featured || $image->is_inline) && in_array(pathinfo($image->filename, PATHINFO_EXTENSION), ['jpg', 'png'], true))
                                        <form method="post" action="{{ route('media.optimize') }}" data-confirm="{{ __('Optimize this image? A smaller WebP file will permanently replace the original.') }}">
                                            @csrf
                                            <input type="hidden" name="ids[]" value="{{ $image->id }}">
                                            <button type="submit" aria-label="{{ __('Optimize image :number', ['number' => $number]) }}" class="{{ $grid ? 'py-2' : 'py-1' }} font-medium text-teal-800 underline underline-offset-2">{{ __('Optimize') }}</button>
                                        </form>
                                    @endif
                                    <form method="post" action="{{ route('media.destroy') }}" data-confirm="{{ __('Remove this image and its thumbnail from the saved article? The article text will stay.') }}">
                                        @csrf
                                        <input type="hidden" name="ids[]" value="{{ $image->id }}">
                                        <button type="submit" aria-label="{{ __('Remove image :number', ['number' => $number]) }}" class="{{ $grid ? 'py-2' : 'py-1' }} text-red-700 underline underline-offset-2">{{ $grid ? __('Remove image') : __('Remove') }}</button>
                                    </form>
                                </div>
                                @if ($grid)
                                    <footer class="border-t border-slate-200 bg-slate-50 px-4 py-3">
                                        <p class="mb-1 text-xs font-medium text-slate-600">{{ __('Saved article') }}</p>
                                        <a href="{{ route('items.show', $image->item_id) }}" class="line-clamp-2 break-words text-sm font-semibold text-slate-900 hover:underline">{{ $image->title }}</a>
                                        <a href="{{ route('items.images', $image->item_id) }}" class="mt-1 inline-flex py-1 text-sm text-teal-800 underline underline-offset-2">{{ __('Manage article images') }}</a>
                                    </footer>
                                @endif
                            </li>
                        @endforeach
                    </ul>

                    <div class="pt-2">
                        {{ $images->links() }}
                    </div>
                </div>
            @endif

            @if ($totalImages > 0)
                <section aria-labelledby="empty-media-heading" class="flex flex-col gap-4 rounded-xl border-2 border-red-300 bg-red-50 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 id="empty-media-heading" class="font-semibold text-red-950">{{ __('Danger zone') }}</h2>
                        <p class="mt-1 text-sm text-red-900">{{ __('Remove every saved image to free the space they use.') }}</p>
                    </div>
                    <button type="button" data-dialog-open="empty-media-dialog" aria-haspopup="dialog"
                        class="shrink-0 cursor-pointer rounded-md bg-red-800 px-4 py-2 text-sm font-semibold text-white hover:bg-red-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-800">{{ __('Empty media library (images)') }}</button>
                </section>

                <dialog id="empty-media-dialog" class="docket-dialog" aria-labelledby="empty-media-title" @if ($errors->emptyMedia->isNotEmpty()) data-open-on-load @endif>
                    <form method="post" action="{{ route('media.empty') }}" class="space-y-3">
                        @csrf
                        <h2 id="empty-media-title" class="text-lg font-semibold text-slate-900">{{ __('Empty media library (images)') }}</h2>
                        <p class="text-sm text-slate-700">{{ __('This permanently removes every saved image. Images: :count. Space used: :size.', ['count' => number_format($totalImages), 'size' => $formatBytes($totalBytes)]) }}</p>
                        <p class="text-sm text-slate-600">{{ __('Articles, their text, highlights, notes and lists stay, as do PDFs and page copies. Links in the Trash keep their images. Backups and offline copies on other devices are not changed now.') }}</p>
                        <label for="empty-media-password" class="block text-sm font-medium text-slate-700">{{ __('Current password') }}</label>
                        <input id="empty-media-password" name="password" type="password" autocomplete="current-password" required autofocus class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-red-500 focus:ring-red-500">
                        <x-input-error :messages="$errors->emptyMedia->get('password')" />
                        <div class="flex items-center justify-between gap-3">
                            <button type="button" data-dialog-close class="text-sm text-slate-600 underline underline-offset-2">{{ __('Cancel') }}</button>
                            <button type="submit" class="rounded-md bg-red-800 px-4 py-2 text-sm font-semibold text-white hover:bg-red-900">{{ __('Remove all images') }}</button>
                        </div>
                    </form>
                </dialog>
            @endif
        </div>
    </div>
</x-app-layout>
