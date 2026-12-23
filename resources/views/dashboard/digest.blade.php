<x-dashboard-panel :area="\App\Enums\Area::Digest" heading-id="digest-title" :title="__('Daily digest')" class="flex flex-col">
    {{-- With nothing picked yet, the row's height is shared above and below. --}}
    <div @class(['my-auto text-center [&_form]:justify-center [&_form]:text-left' => $digest['mode'] === 'off'])>
        @if ($digest['mode'] === 'tag' && ! $allTags->contains('id', $digest['tag_id']))
            <p class="text-sm text-slate-600" role="status">{{ __('The tag chosen for this digest no longer exists. Choose another below.') }}</p>
        @elseif ($digest['mode'] === 'off')
            <x-empty-state :area="\App\Enums\Area::Digest" :message="__('No daily pick yet.')" />
        @else
            <div>
                @forelse ($digestItems as $item)
                    <x-dashboard-row :href="route('items.show', $item)" :title="$item->displayTitle()">{{ $item->host() }}@if ($item->reading_time > 0) · {{ __(':count min', ['count' => $item->reading_time]) }}@endif</x-dashboard-row>
                @empty
                    <p class="text-sm text-slate-600">{{ __('Nothing unread to suggest.') }}</p>
                @endforelse
            </div>
        @endif
        <details class="mt-3 text-sm">
            <summary class="cursor-pointer font-medium text-teal-800">{{ $digest['mode'] === 'off' ? __('Set up a daily pick of what to read') : __('Change') }}</summary>
            <form method="post" action="{{ route('digest.update') }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf
                @method('put')
                <label class="block">{{ __('Pick') }}
                    <select name="mode" class="mt-1 block rounded-md border-slate-300 text-sm">
                        @foreach (['off' => __('Nothing'), 'oldest' => __('The oldest unread'), 'shortest' => __('The shortest unread'), 'tag' => __('Unread from a tag')] as $value => $label)
                            <option value="{{ $value }}" @selected($digest['mode'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">{{ __('Tag') }}
                    <select name="tag_id" class="mt-1 block rounded-md border-slate-300 text-sm">
                        <option value="">{{ __('None') }}</option>
                        @foreach ($allTags as $tag)
                            <option value="{{ $tag->id }}" @selected($digest['tag_id'] === $tag->id)>{{ $tag->name }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($digestEmail)
                    <label class="flex items-center gap-2 py-2">
                        <x-toggle name="email" id="digest-email" :checked="$digest['email']" />
                        {{ __('Email it to me once a day') }}
                    </label>
                    <x-email-hour id="digest-hour" :hour="$emailHour" />
                    @if (config('mail.default') === 'log')
                        <p class="w-full text-slate-600">{{ __('Outgoing email is not set up, so no email is sent until it is.') }}</p>
                    @endif
                @endif
                <x-primary-button>{{ __('Save') }}</x-primary-button>
            </form>
            <x-input-error class="mt-2" :messages="$errors->get('tag_id')" />
        </details>
    </div>
</x-dashboard-panel>
