@php
    $fields = ['domain' => __('domain is'), 'title' => __('title contains'), 'url' => __('address contains')];
    $examples = [
        ['field' => 'domain', 'value' => 'youtube.com', 'tag' => 'video'],
        ['field' => 'title', 'value' => 'recipe', 'tag' => 'recipes'],
        ['field' => 'domain', 'value' => 'github.com', 'tag' => 'code'],
    ];
    $field = old('field', $prefill['field']);
    $control = 'rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500';
@endphp
<x-settings-layout :section="$section">
    <x-input-error :messages="$errors->all()" />

    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <p class="text-sm text-slate-700">{{ __('Like filters in your email: when a new link matches, :app adds the tag or list for you.') }}</p>
        <p class="mt-1 text-sm text-slate-500">{{ __('For example: if the domain is youtube.com, then add the tag video.') }}</p>

        <form method="post" action="{{ route('rules.store') }}" class="mt-4 flex flex-wrap items-center gap-2 text-sm">
            @csrf
            <span aria-hidden="true">{{ __('If') }}</span>
            <label for="field" class="sr-only">{{ __('What to look at') }}</label>
            <select id="field" name="field" class="{{ $control }}">
                @foreach ($fields as $value => $label)
                    <option value="{{ $value }}" @selected($field === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <label for="value" class="sr-only">{{ __('Text to match') }}</label>
            <input id="value" name="value" value="{{ old('value', $prefill['value']) }}" required maxlength="200" placeholder="example.com" class="{{ $control }}">
            <label for="tag">{{ __('then add the tag') }}</label>
            <input id="tag" name="tag" data-tag-input="{{ route('tags.suggest', [], false) }}" data-tag-single value="{{ old('tag', $prefill['tag']) }}" maxlength="100" class="{{ $control }}">
            <label for="reading_list_id">{{ __('and/or the list') }}</label>
            <select id="reading_list_id" name="reading_list_id" class="{{ $control }}">
                <option value="">{{ __('None') }}</option>
                @foreach ($lists as $list)
                    <option value="{{ $list->id }}" @selected((string) old('reading_list_id') === (string) $list->id)>{{ $list->name }}</option>
                @endforeach
            </select>
            <x-primary-button>{{ __('Add rule') }}</x-primary-button>
        </form>
    </section>

    <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-lg font-medium text-slate-900">{{ __('Your rules') }}</h2>
            @if ($limit !== null)
                <p class="text-sm text-slate-500">{{ __(':used of :limit', ['used' => $rules->count(), 'limit' => $limit]) }}</p>
            @endif
        </div>
        @if ($rules->isEmpty())
            <p class="mt-3 text-sm text-slate-600">{{ __('No rules yet. Start with an example:') }}</p>
            <ul class="mt-2 space-y-2 text-sm">
                @foreach ($examples as $example)
                    <li>
                        <a href="{{ route('settings.show', ['section' => 'rules'] + $example) }}" class="text-teal-800 underline underline-offset-2">
                            {{ __('If :field :value then add the tag :tag', ['field' => $fields[$example['field']], 'value' => $example['value'], 'tag' => $example['tag']]) }}
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            <ul class="mt-4 divide-y divide-slate-100">
                @foreach ($rules as $rule)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <p class="min-w-0 break-all">
                            {{ __('If') }} {{ $fields[$rule->field] ?? $rule->field }}
                            <span class="font-medium">{{ $rule->value }}</span> {{ __('then add') }}
                            @if ($rule->tag)
                                {{ __('tag :name', ['name' => $rule->tag]) }}{{ $rule->readingList ? ', ' : '' }}
                            @endif
                            @if ($rule->readingList)
                                {{ __('list :name', ['name' => $rule->readingList->name]) }}
                            @endif
                        </p>
                        <div class="flex gap-2">
                            <form method="post" action="{{ route('rules.apply', $rule) }}">
                                @csrf
                                <button type="submit" class="rounded-md border border-slate-300 bg-white px-3 py-1.5">{{ __('Apply to saved links') }}</button>
                            </form>
                            <form method="post" action="{{ route('rules.destroy', $rule) }}" data-confirm="{{ __('Delete this rule? Tags and lists it added stay.') }}" data-confirm-label="{{ __('Delete rule') }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="rounded-md border border-slate-300 bg-white px-3 py-1.5">{{ __('Delete') }}</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-settings-layout>
