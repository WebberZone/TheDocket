@if ($pdfs && ($pdfs['count'] > 0 || $pdfs['export']))
    @php($building = ($pdfs['export']['state'] ?? null) === 'running')
    @if ($building)
        {{-- Without JavaScript, reloading shows progress and, with no queue worker, carries the work on. --}}
        @push('head')
            <noscript><meta http-equiv="refresh" content="15"></noscript>
        @endpush
    @endif
    <section data-progress="pdfs" aria-label="{{ __('PDFs') }}" class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4" @if ($building) data-progress-poll @endif>
            <div class="min-w-0 flex-1 basis-64">
                <x-section-heading :area="\App\Enums\Area::Pdfs" :title="__('PDFs')" />
                <p class="mt-1 text-sm text-slate-600">{{ trans_choice(':count PDF, :size|:count PDFs, :size', $pdfs['count'], ['count' => number_format($pdfs['count']), 'size' => $formatBytes($pdfs['bytes'])]) }}</p>
                @if ($building)
                    <p class="mt-1 text-sm font-medium text-slate-700" role="status">{{ $pdfs['progress'] }}@if ($pdfs['needsPage']) {{ __('Keep this page open until it finishes.') }}@endif</p>
                @elseif ($pdfs['ready'])
                    <p class="mt-1 text-sm"><a href="{{ route('media.pdfs.download') }}" data-no-progress class="font-medium text-teal-800 underline">{{ __('Download your zip (:size)', ['size' => $formatBytes($pdfs['export']['size'])]) }}</a></p>
                    @if ($pdfs['export']['message'] ?? null)
                        <p class="mt-1 text-sm text-amber-800" role="status">{{ $pdfs['export']['message'] }}</p>
                    @endif
                @elseif (($pdfs['export']['state'] ?? null) === 'failed')
                    <p class="mt-1 text-sm text-red-700" role="status">{{ $pdfs['export']['message'] }}</p>
                @endif
                <x-input-error class="mt-1" :messages="$errors->get('pdfs')" />
            </div>
            @if ($pdfs['count'] > 0)
                <form method="post" action="{{ route('media.pdfs.start') }}">
                    @csrf
                    <button type="submit" @disabled($building) class="rounded-md bg-teal-700 px-3 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:opacity-40">{{ __('Download PDFs') }}</button>
                </form>
            @endif
        </div>
    </section>
@endif
