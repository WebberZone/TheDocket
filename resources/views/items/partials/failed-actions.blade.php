@if (! $refreshFailed)
    <form method="post" action="{{ route('items.keep-link', $item) }}">
        @csrf
        <button type="submit" class="min-h-8 px-1 text-slate-600 hover:text-teal-800">{{ __('Keep as link') }}</button>
    </form>
@endif
<form method="post" action="{{ route('items.retry', $item) }}">
    @csrf
    <button type="submit" class="min-h-8 px-1 text-slate-600 hover:text-teal-800">{{ __('Try again') }}</button>
</form>
