<a href="{{ route('items.show', $item) }}" class="block shrink-0" tabindex="-1" aria-hidden="true">
    <img src="{{ app(\App\Services\ThumbnailService::class)->preview($item) }}" alt="" loading="lazy" class="h-16 w-20 rounded-md object-cover sm:h-20 sm:w-28">
</a>
