@props(['type' => 'success', 'message' => null])

@if ($message || session('status'))
    @php
        $alertMessage = $message ?? match (session('status')) {
            \Laravel\Fortify\Fortify::TWO_FACTOR_AUTHENTICATION_ENABLED => __('Enter a code from your authenticator app to finish setup.'),
            \Laravel\Fortify\Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED => __('Two-factor authentication is enabled. Save your recovery codes now.'),
            \Laravel\Fortify\Fortify::TWO_FACTOR_AUTHENTICATION_DISABLED => __('Two-factor authentication is disabled.'),
            \Laravel\Fortify\Fortify::RECOVERY_CODES_GENERATED => __('Save your new recovery codes. Your previous codes no longer work.'),
            default => session('status'),
        };
        $alertType = $type;

        // Auto-detect type from message content.
        if (! $message && session('status')) {
            $status = session('status');
            if (str_contains(strtolower($status), 'error') || str_contains(strtolower($status), 'failed')) {
                $alertType = 'error';
            }
        }
    @endphp

    <div
        class="mb-6 p-4 rounded-md @if ($alertType === 'error') bg-red-50 border border-red-200 @elseif ($alertType === 'info') bg-blue-50 border border-blue-200 @else bg-green-50 border border-green-200 @endif">
        <p
            class="text-sm @if ($alertType === 'error') text-red-800 @elseif ($alertType === 'info') text-blue-800 @else text-green-800 @endif">
            {{ $alertMessage }}
        </p>
        @if (! $message && session('saved_item'))
            <a href="{{ route('items.show', session('saved_item')) }}" class="mt-2 inline-block text-sm font-semibold text-green-900 underline underline-offset-2">{{ __('Open it') }}</a>
        @endif
        @if (! $message && session('undo_archive'))
            <form method="post" action="{{ route('items.bulk') }}" class="mt-2">
                @csrf
                <input type="hidden" name="action" value="unarchive">
                @foreach (session('undo_archive') as $id)
                    <input type="hidden" name="ids[]" value="{{ $id }}">
                @endforeach
                <button type="submit" data-undo aria-keyshortcuts="u" class="cursor-pointer text-sm font-semibold text-green-900 underline underline-offset-2">{{ __('Undo') }} <span data-key-hint aria-hidden="true" class="font-normal pointer-coarse:hidden">(U)</span></button>
            </form>
        @endif
        @if (! $message && session('undo'))
            <form method="post" action="{{ route('trash.restore') }}" class="mt-2">
                @csrf
                @foreach (session('undo') as $id)
                    <input type="hidden" name="ids[]" value="{{ $id }}">
                @endforeach
                <button type="submit" data-undo aria-keyshortcuts="u" class="cursor-pointer text-sm font-semibold text-green-900 underline underline-offset-2">{{ __('Undo') }} <span data-key-hint aria-hidden="true" class="font-normal pointer-coarse:hidden">(U)</span></button>
            </form>
        @endif
    </div>
@endif