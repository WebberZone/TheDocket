<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold leading-tight text-slate-800">{{ __('Lists') }}</h1>
        <p class="mt-1 max-w-2xl text-sm text-slate-600">{{ __('Lists collect links around a topic or project. A link can be in several lists; tags are lighter labels you can use across your library.') }}</p>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <button type="button" data-dialog-open="create-list-dialog" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800">{{ __('Create list') }}</button>

            @if ($lists->isEmpty())
                <div class="rounded-lg border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-slate-600">{{ __('Your lists will appear here. Create one to start collecting links by topic or project.') }}</div>
            @else
                <ul class="divide-y divide-slate-200 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                    @foreach ($lists as $list)
                        <li class="flex items-center gap-4 p-4">
                            <a href="{{ route('lists.show', $list) }}" class="min-w-0 flex-1 font-semibold text-teal-800 underline underline-offset-2">{{ $list->name }}</a>
                            <span class="text-sm text-slate-500">{{ trans_choice(':count link|:count links', $list->items_count) }}</span>
                            <form method="post" action="{{ route('lists.destroy', $list) }}" data-confirm="{{ __('Delete this list? The saved links will stay in your library.') }}">
                                @csrf
                                @method('delete')
                                <button type="submit" class="min-h-8 px-1 text-sm text-red-700 underline underline-offset-2">{{ __('Delete') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <dialog id="create-list-dialog" class="docket-dialog" aria-labelledby="create-list-title" @if ($errors->has('name')) data-open-on-load @endif>
        <form method="post" action="{{ route('lists.store') }}">
            @csrf
            <h2 id="create-list-title" class="text-lg font-semibold text-slate-900">{{ __('Create a list') }}</h2>
            <label for="list-name" class="mt-4 block text-sm font-medium text-slate-700">{{ __('List name') }}</label>
            <input id="list-name" name="name" type="text" maxlength="100" required autofocus value="{{ old('name') }}" placeholder="{{ __('For example, WordPress') }}" class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-teal-500 focus:ring-teal-500">
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
            <div class="mt-6 flex justify-end gap-3">
                <button type="button" data-dialog-close class="rounded-md border border-slate-300 px-4 py-2 text-sm">{{ __('Cancel') }}</button>
                <x-primary-button>{{ __('Create list') }}</x-primary-button>
            </div>
        </form>
    </dialog>
</x-app-layout>
