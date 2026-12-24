<x-app-layout>
    <x-slot name="header">
        <x-page-header :area="\App\Enums\Area::ImportExport" :title="__('Choose columns')" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-600">{{ __('Say which column of your file holds what. Only the link is required. A folder becomes a reading list, except these: Archive or Archived archives the link, Starred makes it a favorite, and Unread, Inbox and Unsorted are left out.') }}</p>

                <form method="post" action="{{ route('import.columns.store') }}" class="mt-5 space-y-4">
                    @csrf
                    @foreach ([
                        'url' => __('Link'),
                        'title' => __('Title'),
                        'tags' => __('Tags'),
                        'folder' => __('Folder'),
                        'date' => __('Saved date'),
                        'status' => __('Read or archived'),
                        'favourite' => __('Favorite'),
                        'note' => __('Note'),
                    ] as $field => $label)
                        <div class="flex flex-col gap-1 sm:flex-row sm:items-center">
                            <label for="column-{{ $field }}" class="text-sm font-medium text-slate-700 sm:w-48">{{ $label }}</label>
                            <select id="column-{{ $field }}" name="columns[{{ $field }}]" @required($field === 'url')
                                class="rounded-md border-slate-300 text-sm shadow-sm focus:border-teal-500 focus:ring-teal-500">
                                <option value="">{{ __('Not in this file') }}</option>
                                @foreach ($header as $position => $name)
                                    <option value="{{ $position }}" @selected((string) old('columns.'.$field, $guess[$field] ?? '') === (string) $position)>{{ $name !== '' ? $name : __('Column :number', ['number' => $position + 1]) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <x-input-error :messages="$errors->get('columns.url')" />
                    <x-primary-button>{{ __('Import') }}</x-primary-button>
                </form>
            </section>

            @if ($sample !== [])
                <section class="overflow-x-auto rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-medium text-slate-900">{{ __('First rows') }}</h2>
                    <table class="mt-3 min-w-full text-left text-sm">
                        <thead>
                            <tr>
                                @foreach ($header as $name)
                                    <th scope="col" class="border-b border-slate-200 px-2 py-1 font-medium text-slate-700">{{ $name }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sample as $row)
                                <tr>
                                    @foreach ($header as $position => $name)
                                        <td class="max-w-xs truncate border-b border-slate-100 px-2 py-1 text-slate-600">{{ $row[$position] ?? '' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
