@props(['href', 'title'])
<a class="block border-t border-slate-100 py-3 hover:bg-slate-50" href="{{ $href }}">
    <span class="block font-medium">{{ $title }}</span>
    <span class="mt-1 block truncate text-sm text-slate-600">{{ $slot }}</span>
</a>
