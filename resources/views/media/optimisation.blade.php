<section aria-label="{{ __('WebP optimization') }}" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
    <div class="min-w-0 flex-1 basis-64">
        <h2 class="font-semibold text-slate-900">{{ __('WebP optimization') }}</h2>
        @if (! $canOptimize)
            <p class="mt-1 text-sm text-slate-600">{{ __('This server needs PHP GD with WebP support to optimize images.') }}</p>
        @elseif ($optimizing)
            @php($done = $optimization['converted'] + $optimization['skipped'] + $optimization['failed'])
            <p class="mt-1 text-sm text-slate-600" role="status">
                <span data-media-count>{{ $done }}</span> / {{ $optimization['total'] }} {{ __('processed. You can close this tab.') }}
            </p>
            <progress class="mt-2 h-2 w-full accent-teal-700" data-media-progress="{{ route('media.optimize.status') }}"
                aria-label="{{ __('Images processed') }}" value="{{ $done }}" max="{{ max(1, $optimization['total']) }}"></progress>
        @else
            <p class="mt-1 text-sm text-slate-600">{{ __('Replace JPEG and PNG article images only when WebP is smaller. Quality: :quality.', ['quality' => settings('images.webp_quality')]) }}</p>
            @if ($optimization)
                <p class="mt-1 text-sm font-medium text-teal-800" role="status">
                    @if ($optimization['total'] === 0)
                        {{ __('No eligible images found in the last selection.') }}
                    @else
                        {{ __('Last run: :converted converted, :skipped skipped, :failed failed. Saved :saved.', [
                            'converted' => $optimization['converted'], 'skipped' => $optimization['skipped'],
                            'failed' => $optimization['failed'], 'saved' => $formatBytes($optimization['saved']),
                        ]) }}
                    @endif
                </p>
            @endif
        @endif
    </div>
    @if ($canOptimize && ! $optimizing && $totalImages)
        @if ($optimization && $optimization['failed'])
            <form method="post" action="{{ route('media.optimize.retry') }}" data-confirm="{{ __('Retry the failed images and replace originals when WebP is smaller?') }}">
                @csrf
                <x-secondary-button type="submit">{{ __('Retry failed') }}</x-secondary-button>
            </form>
        @endif
        <form method="post" action="{{ route('media.optimize.all') }}" data-confirm="{{ __('Optimize all eligible images across the entire library, including those outside these filters? Smaller WebP files will permanently replace the originals.') }}">
            @csrf
            <button type="submit" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800">{{ __('Optimize all') }}</button>
        </form>
    @endif
</section>
