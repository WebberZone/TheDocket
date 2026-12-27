<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::Capture" :title="__('Browser and phone')" :description="__('Review a link before saving it with the bookmarklet, phone share sheets or iPhone Shortcut.')" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto grid max-w-7xl gap-5 px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
            <section aria-labelledby="bookmarklet-heading" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="bookmarklet-heading" class="text-lg font-semibold text-slate-900">{{ __('Desktop: bookmarklet') }}</h2>
                <p class="mt-2 text-sm text-slate-600">{{ __('Drag this button to your browser bookmarks bar. On any page, select it to open a preview; choose Save link only when you are ready.') }}</p>
                <div class="mt-5">
                    <a href="{{ $bookmarklet }}" draggable="true"
                        class="inline-flex items-center gap-2 rounded-md bg-teal-800 px-4 py-3 text-sm font-semibold text-white shadow-sm hover:bg-teal-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-800">
                        <x-application-logo class="h-5 w-5" /> {{ __('Save to :app') }}
                    </a>
                </div>
                <p class="mt-3 text-xs text-slate-500">{{ __('If your bookmarks bar is hidden, turn it on in your browser settings first.') }}</p>
            </section>

            @if (app(\App\Services\Features::class)->enabled(\App\Enums\Feature::Pdfs))
            <section aria-labelledby="pdf-heading" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="pdf-heading" class="text-lg font-semibold text-slate-900">{{ __('Upload a PDF') }}</h2>
                <p class="mt-2 text-sm text-slate-600">{{ __('Keep a PDF from your device. A link to a PDF can be saved like any other link. Where the server can read a PDF\'s text, you can search and highlight it.') }}</p>
                <form method="post" action="{{ route('pdfs.store') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-center gap-3">
                    @csrf
                    @php($pdfLimit = (int) \App\Support\Uploads::limitKb((int) config('docket.pdf.max_kb')))
                    <input name="pdf" type="file" accept="application/pdf,.pdf" required aria-label="{{ __('PDF file') }}" class="text-sm"
                        data-max-bytes="{{ $pdfLimit * 1024 }}" data-too-large="{{ __('That file is larger than :size.', ['size' => \App\Support\Uploads::format($pdfLimit)]) }}">
                    <x-primary-button>{{ __('Upload') }}</x-primary-button>
                </form>
                <x-input-error class="mt-2" :messages="$errors->get('pdf')" />
                @if (request()->boolean('too_large'))
                    <p class="mt-2 text-sm text-red-600" role="alert">{{ __('That file is larger than :size.', ['size' => \App\Support\Uploads::format($pdfLimit)]) }}</p>
                @endif
            </section>
            @endif

            <section aria-labelledby="extensions-heading" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="extensions-heading" class="text-lg font-semibold text-slate-900">{{ __('Browser extensions') }}</h2>
                <p class="mt-2 text-sm text-slate-600">{{ __('These extensions are being developed. There are no official store versions to install yet.') }}</p>
                <p class="mt-2 text-sm text-slate-600">{{ __('To connect one, open its settings, enter this site’s address and choose Connect to :app, then Allow. Disconnect it in Settings → Security.') }}</p>
                <ul class="mt-4 space-y-3 text-sm">
                    <li><span class="font-medium text-slate-800">{{ __('Chrome') }}</span> <span class="text-slate-600">— {{ __('In development; not available from the Chrome Web Store yet.') }}</span></li>
                    <li><span class="font-medium text-slate-800">{{ __('Firefox') }}</span> <span class="text-slate-600">— {{ __('In development; not available from Firefox Add-ons yet.') }}</span></li>
                    <li><span class="font-medium text-slate-800">{{ __('Safari') }}</span> <span class="text-slate-600">— {{ __('In development; no Safari extension is available to install yet.') }}</span></li>
                </ul>
            </section>

            <section aria-labelledby="ios-heading" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="ios-heading" class="text-lg font-semibold text-slate-900">{{ __('iPhone and iPad: Shortcut') }}</h2>
                <p class="mt-2 text-sm text-slate-600">{{ __('Add Share to :app, then share a page from Safari. The first time it asks for your :app HTTPS address (iOS 27 or iPadOS 27 and later). It opens a confirmation page; nothing is saved until you press Save link.') }}</p>
                <ol class="mt-4 list-decimal space-y-2 pl-5 text-sm text-slate-700">
                    <li>{{ __('Tap Share to :app and choose Shortcuts in the share sheet. If Shortcuts is not offered, use Download Share to :app instead and open the file in Shortcuts.') }}</li>
                    <li>{{ __('The first time you run it, enter your :app HTTPS address. It is saved in the Shortcut’s storage; no API token is used.') }}</li>
                    <li>{{ __('In Safari, tap Share and choose Share to :app. Review the page, then choose Save link or Cancel.') }}</li>
                </ol>
                <button type="button" data-shortcut-share data-shortcut-url="{{ route('capture.shortcut.download') }}" data-shortcut-title="{{ $shortcut }}" disabled hidden
                    class="mt-5 inline-flex w-full items-center justify-center rounded-md bg-teal-800 px-4 py-3 text-sm font-semibold text-white shadow-sm hover:bg-teal-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-800 disabled:cursor-not-allowed disabled:opacity-60 md:hidden">
                    {{ __('Share to :app') }}
                </button>
                <p data-shortcut-share-status role="status" aria-live="polite" class="mt-2 text-sm text-slate-600 md:hidden"></p>
                <a href="{{ route('capture.shortcut.download') }}" download
                    class="mt-5 inline-flex items-center rounded-md bg-teal-800 px-4 py-3 text-sm font-semibold text-white shadow-sm hover:bg-teal-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-800">
                    {{ __('Download Share to :app') }}
                </a>
                <div class="mt-4 text-xs text-slate-600">
                    <h3 class="font-semibold text-slate-800">{{ __('Wrong saved address?') }}</h3>
                    <ol class="mt-2 list-decimal space-y-1 pl-5">
                        <li>{{ __('In Shortcuts, open the Share Sheet collection, then … beside Share to :app → Details → Storage → docket_url.') }}</li>
                        <li>{{ __('Replace only the URL value, for example https://read.example.com. Or open docket_url and tap its red Delete button to be asked again. Keep the name docket_url unchanged; do not change the blue key in Get Stored Content; do not reinstall.') }}</li>
                        <li>{{ __('Return to Safari and tap Share → Share to :app. This Safari share sheet runs the Shortcut. The preview uses your :app sign-in and returns to the preview after login.') }}</li>
                    </ol>
                </div>
            </section>

            <section aria-labelledby="android-heading" class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 id="android-heading" class="text-lg font-semibold text-slate-900">{{ __('Android: installed :app app') }}</h2>
                <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm text-slate-700">
                    <li>{{ __('Open your :app site in Chrome and choose Install app or Add to Home screen.') }}</li>
                    <li>{{ __('From another app, tap Share and choose :app.') }}</li>
                    <li>{{ __('Review the preview in :app, then choose Save link. Cancel returns without saving.') }}</li>
                </ol>
                <p class="mt-3 text-xs text-slate-500">{{ __('Android uses your signed-in :app session. It does not need an API token or a separate Shortcut.') }}</p>
            </section>
        </div>
    </div>
</x-app-layout>
