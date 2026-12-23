{{-- One outside service: a summary that opens to its own fields. The slot holds anything particular to its kind. --}}
@props(['connection', 'action', 'kind', 'connectable' => true, 'inUse' => false, 'prefill' => [], 'confirm' => null])

@php
    $id = $connection->id();
    $status = $connection->status();
    $bag = $errors->getBag('connection-'.$id);
    $connected = $status !== \App\Services\Connections\ConnectionStatus::NotConnected;
    // A key typed before the password check would be thrown away, so ask first.
    $locked = $connectable && ! \App\Http\Middleware\RequirePassword::recentlyConfirmed();
    $unlock = $locked ? route('connections.unlock', ['kind' => $kind, 'connection' => $id]) : null;
    // Not connected yet, there is nothing to show until then: the card is a link.
    $asLink = $locked && ! $connected;
@endphp

<{{ $asLink ? 'div' : 'details' }} id="connection-{{ $id }}" @if ($bag->any() || session('connection') === $id || $prefill !== []) open @endif class="rounded-lg border border-slate-200 bg-white shadow-sm">
    <{{ $asLink ? 'a' : 'summary' }} @if ($asLink) href="{{ $unlock }}" @endif class="flex cursor-pointer list-none flex-wrap [&::-webkit-details-marker]:hidden items-start gap-3 p-4 focus-visible:outline-2 focus-visible:outline-teal-700 sm:flex-nowrap">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
            <x-icon :name="$connection->icon()" />
        </span>
        <span class="min-w-0 flex-1">
            <span class="flex flex-wrap items-center gap-2">
                <span class="font-medium text-slate-900">{{ __($connection->name()) }}</span>
                @if ($connection->beta())
                    <x-beta-badge />
                @endif
                @if ($connectable)
                    <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $status->classes() }}">{{ __($status->label()) }}</span>
                @endif
                @if ($inUse)
                    <span class="rounded-full bg-teal-700 px-2 py-0.5 text-xs font-medium text-white">{{ __('In use') }}</span>
                @endif
            </span>
            <span class="mt-1 block text-sm text-slate-600">{{ __($connection->description()) }}</span>
        </span>
        <span class="shrink-0 rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700">
            {{ ! $connectable ? __('Set up') : ($connected ? __('Manage') : __('Connect')) }}
        </span>
    </{{ $asLink ? 'a' : 'summary' }}>

    {{-- A locked card is one link with nothing to open, so its guide sits under it. --}}
    @if ($asLink && $connection->guide() !== null)
        <p class="border-t border-slate-200 px-4 py-2"><x-guide-link :slug="$connection->guide()" /></p>
    @endif

    @unless ($asLink)
    <div class="space-y-4 border-t border-slate-200 p-4">
        @if ($connection->problem() !== null)
            <p class="text-sm text-amber-900">{{ $connection->problem() }}</p>
        @endif

        {{ $slot }}

        @if ($locked)
            <p class="text-sm"><a href="{{ $unlock }}" class="font-medium text-teal-800 underline underline-offset-2">{{ __('Confirm your password to change this') }}</a></p>
        @elseif ($connectable && $connection->fields() !== [])
            <form method="post" action="{{ $action }}" class="max-w-xl space-y-4">
                @csrf
                @method('put')
                @foreach ($connection->fields() as $field)
                    @php
                        $input = $id.'-'.$field->name;
                        $name = ($field->secret ? 'secret' : 'connection').'['.$field->name.']';
                        $stored = $connection->value($field->name);
                        $value = $field->secret ? '' : ($bag->any() ? old('connection.'.$field->name) : ($prefill[$field->name] ?? $stored ?? $field->default));
                    @endphp
                    <div>
                        <x-input-label :for="$input" :value="$field->secret && $stored !== null ? __('Replace :name', ['name' => preg_match('/^\p{Lu}{2}/u', __($field->label)) ? __($field->label) : \Illuminate\Support\Str::lcfirst(__($field->label))]) : __($field->label)" />
                        @if ($field->type === 'select')
                            <select id="{{ $input }}" name="{{ $name }}" class="mt-1 block w-full rounded-md border-slate-300 shadow-sm">
                                @foreach ($field->options as $option => $label)
                                    <option value="{{ $option }}" @selected((string) $value === (string) $option)>{{ __($label) }}</option>
                                @endforeach
                            </select>
                        @else
                            <x-text-input :id="$input" :name="$name" :type="$field->type" :value="$value" :autocomplete="$field->secret ? 'new-password' : 'off'" class="mt-1 block w-full" />
                        @endif
                        @if ($field->secret && $stored !== null)
                            <p class="mt-1 text-sm text-slate-600">{{ __('Stored, encrypted. Leave blank to keep it.') }}</p>
                        @endif
                        @if ($field->help !== null)
                            <p class="mt-1 text-sm text-slate-600">{{ __($field->help) }}</p>
                        @endif
                        <x-input-error :messages="$bag->get($field->name)" />
                    </div>
                @endforeach
                <x-input-error :messages="$bag->get('connection')" />
                <x-primary-button>{{ $connected ? __('Save') : __('Connect') }}</x-primary-button>
            </form>
        @endif

        <div class="flex flex-wrap items-center gap-4">
            @if ($connected && ! $locked)
                <form method="post" action="{{ $action }}" data-confirm="{{ $confirm ?? __('Disconnect :name? Its stored details are removed.', ['name' => $connection->name()]) }}">
                    @csrf
                    @method('delete')
                    <button type="submit" class="text-sm text-red-700 underline underline-offset-2">{{ __('Disconnect') }}</button>
                </form>
            @endif
            @if ($connection->guide() !== null)
                <x-guide-link :slug="$connection->guide()" />
            @endif
            @if ($connection->beta())
                @if ($support = \App\Support\Branding::supportUrl())
                    <a href="{{ $support }}" target="_blank" rel="noopener noreferrer" class="text-sm text-slate-600 underline underline-offset-2">{{ __('Report a problem') }}</a>
                @endif
            @endif
        </div>
    </div>
    @endunless
</{{ $asLink ? 'div' : 'details' }}>
