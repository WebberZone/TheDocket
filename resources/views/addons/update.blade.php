@if ($update)
    <div class="mt-3 rounded-md bg-slate-50 p-3 text-sm text-slate-700">
        <p class="font-medium">{{ __('Version :version is available.', ['version' => $update->version]) }}</p>
        @if ($update->changelog !== '')
            <p class="mt-2 whitespace-pre-wrap break-words">{{ $update->changelog }}</p>
        @endif
        @if (! $update->requires->allows(\App\Support\Docket::VERSION))
            <p class="mt-2">{{ __('This update requires Docket :docket and PHP :php.', ['docket' => $update->requires->docket, 'php' => $update->requires->php]) }}</p>
        @elseif (! $paused)
            <form method="post" action="{{ route('addons.update', $id, false) }}" class="mt-2">
                @csrf
                <input type="hidden" name="version" value="{{ $update->version }}">
                <x-secondary-button type="submit">{{ __('Install add-on update') }}</x-secondary-button>
            </form>
        @endif
    </div>
@endif
