<section aria-labelledby="digest-title" class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-slate-200 wrap-anywhere">
    <x-section-heading :area="\App\Enums\Area::Digest" :title="__('Daily digest')" id="digest-title" />
    @if ($digest['mode'] === 'tag' && ! $allTags->contains('id', $digest['tag_id']))
        <p class="mt-2 text-sm text-slate-600" role="status">{{ __('The tag chosen for this digest no longer exists. Choose another below.') }}</p>
    @elseif ($digest['mode'] !== 'off')
        <div class="mt-2">
            @forelse ($digestItems as $item)
                <a class="block border-t border-slate-100 py-3 hover:bg-slate-50" href="{{ route('items.show', $item) }}"><span class="font-medium">{{ $item->displayTitle() }}</span><span class="mt-1 block text-sm text-slate-600">{{ $item->host() }}@if ($item->reading_time > 0) · {{ __(':count min', ['count' => $item->reading_time]) }}@endif</span></a>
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
                    <input type="checkbox" name="email" value="1" class="rounded border-slate-300" @checked($digest['email'])>
                    {{ __('Email it to me once a day') }}
                </label>
                @if (config('mail.default') === 'log')
                    <p class="w-full text-slate-600">{{ __('Outgoing email is not set up, so no digest email is sent until it is.') }}</p>
                @endif
            @endif
            <x-primary-button>{{ __('Save') }}</x-primary-button>
        </form>
        <x-input-error class="mt-2" :messages="$errors->get('tag_id')" />
    </details>
</section>
