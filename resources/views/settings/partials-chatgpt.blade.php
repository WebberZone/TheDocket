{{-- Inside the ChatGPT card: the notice, the two sign-in steps and, once connected, where to manage access. --}}
@php $account = $provider->account(); $url = session('chatgpt.authorize_url'); @endphp
<ul class="list-disc space-y-1 pl-5 text-sm text-slate-600">
    <li>{{ __('Docket is independent of OpenAI.') }}</li>
    <li>{{ __('This is a preview that may change.') }}</li>
    <li>{{ __('It is for your own requests only, and uses your plan\'s limits.') }}</li>
</ul>

@if ($url !== null)
    <div class="max-w-xl space-y-3">
        <p class="text-sm text-slate-700">{{ __('1.') }} <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-teal-800 underline underline-offset-2">{{ __('Open ChatGPT sign-in') }}</a> {{ __('and approve access. Keep this tab open.') }}</p>
        <p class="text-sm text-slate-600">{{ __('2. Your browser then shows "This site can\'t be reached". That is expected: copy the whole address from the address bar and paste it here within 15 minutes.') }}</p>
        <form method="post" action="{{ route('ai.chatgpt.finish') }}" class="space-y-2">
            @csrf
            <x-input-label for="chatgpt-address" :value="__('Address starting with http://127.0.0.1')" />
            <x-text-input id="chatgpt-address" name="secret[address]" type="text" autocomplete="off" class="block w-full" />
            <x-input-error :messages="$errors->getBag('connection-chatgpt')->get('address')" />
            <x-primary-button>{{ __('Finish signing in') }}</x-primary-button>
        </form>
    </div>
@endif

@if ($url === null)
    <x-input-error :messages="$errors->getBag('connection-chatgpt')->get('address')" />
@endif
<x-input-error :messages="$errors->getBag('connection-chatgpt')->get('connection')" />

<div class="flex flex-wrap items-center gap-3">
    <form method="post" action="{{ route('ai.chatgpt.start') }}">
        @csrf
        @if ($account->connected())
            <input type="hidden" name="switch" value="1">
        @endif
        <x-secondary-button type="submit">{{ $account->connected() ? __('Switch workspace') : __('Sign in with ChatGPT') }}</x-secondary-button>
    </form>
    @if ($account->connected() && $account->manageUrl() !== null)
        <a href="{{ $account->manageUrl() }}" target="_blank" rel="noopener noreferrer" class="text-sm text-slate-600 underline underline-offset-2">{{ __('Manage access in ChatGPT') }}</a>
    @endif
</div>
