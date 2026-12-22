<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold leading-tight text-slate-800">{{ __('Rules') }}</h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Add a tag or a list to links as they are saved. Title rules run again once the page title has been fetched.') }}</p>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <p class="rounded-lg border border-teal-200 bg-teal-50 p-4 text-sm text-teal-900" role="status">{{ session('status') }}</p>
            @endif
            <x-input-error :messages="$errors->all()" />

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Add a rule') }}</h2>
                <form method="post" action="{{ route('rules.store') }}" class="mt-4 flex flex-wrap items-end gap-3 text-sm">
                    @csrf
                    <div>
                        <x-input-label for="field" :value="__('If the')" />
                        <select id="field" name="field" class="mt-1 rounded-md border-slate-300 text-sm">
                            <option value="domain" @selected(old('field') === 'domain')>{{ __('domain is') }}</option>
                            <option value="title" @selected(old('field') === 'title')>{{ __('title contains') }}</option>
                            <option value="url" @selected(old('field') === 'url')>{{ __('address contains') }}</option>
                        </select>
                    </div>
                    <div>
                        <x-input-label for="value" :value="__('Match')" />
                        <x-text-input id="value" name="value" class="mt-1 block" :value="old('value')" required maxlength="200" />
                    </div>
                    <div>
                        <x-input-label for="tag" :value="__('add the tag')" />
                        <x-text-input id="tag" name="tag" class="mt-1 block" :value="old('tag')" maxlength="100" />
                    </div>
                    <div>
                        <x-input-label for="reading_list_id" :value="__('and/or the list')" />
                        <select id="reading_list_id" name="reading_list_id" class="mt-1 rounded-md border-slate-300 text-sm">
                            <option value="">{{ __('None') }}</option>
                            @foreach ($lists as $list)
                                <option value="{{ $list->id }}" @selected((string) old('reading_list_id') === (string) $list->id)>{{ $list->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-primary-button>{{ __('Add rule') }}</x-primary-button>
                </form>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-medium text-slate-900">{{ __('Your rules') }}</h2>
                <ul class="mt-4 divide-y divide-slate-100">
                    @forelse ($rules as $rule)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                            <p class="min-w-0 break-all">
                                {{ ['domain' => __('Domain is'), 'title' => __('Title contains'), 'url' => __('Address contains')][$rule->field] ?? $rule->field }}
                                <span class="font-medium">{{ $rule->value }}</span>:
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
                                <form method="post" action="{{ route('rules.destroy', $rule) }}">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" class="rounded-md border border-slate-300 bg-white px-3 py-1.5">{{ __('Delete') }}</button>
                                </form>
                            </div>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-600">{{ __('You have no rules yet.') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-app-layout>
