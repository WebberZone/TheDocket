{{-- Instead of a guarded form: what is typed before the password check would be lost. --}}
@props(['section'])
<p {{ $attributes->class('text-sm') }}><a href="{{ route('settings.unlock', $section) }}" class="font-medium text-teal-800 underline underline-offset-2">{{ __('Confirm your password to change this') }}</a></p>
