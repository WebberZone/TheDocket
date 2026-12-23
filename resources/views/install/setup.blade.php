@extends('install.layout')

@section('content')
    <h2>Set up Docket</h2>
    <p>
        Docket is a single-user app: this creates the one account you will
        log in with (there is no registration screen).
    </p>

    @if ($installError)
        <div class="banner error">
            Installation failed: {{ $installError }}
        </div>
    @endif

    {{-- No @csrf: these routes run before the session store exists and are
         disabled entirely once the owner account has been created.
         Relative action, not route(): before .env exists the app defaults
         to APP_ENV=production and forces https URLs, which breaks installs
         served over plain http. --}}
    <form method="POST" action="/install/setup">
        <label for="url">Site URL</label>
        <input type="url" id="url" name="url" required
               value="{{ $input['url'] ?? '' }}">
        @if ($errors->has('url'))
            <p class="field-error">{{ $errors->first('url') }}</p>
        @endif

        <label for="name">Your name</label>
        <input type="text" id="name" name="name" required
               value="{{ $input['name'] ?? '' }}">
        @if ($errors->has('name'))
            <p class="field-error">{{ $errors->first('name') }}</p>
        @endif

        <label for="email">Email (used to log in)</label>
        <input type="email" id="email" name="email" required
               value="{{ $input['email'] ?? '' }}">
        @if ($errors->has('email'))
            <p class="field-error">{{ $errors->first('email') }}</p>
        @endif

        <label for="timezone">Timezone</label>
        <select id="timezone" name="timezone" required data-browser-timezone>
            @foreach ($timezones as $timezone)
                <option value="{{ $timezone }}" @selected(($input['timezone'] ?? 'UTC') === $timezone)>{{ $timezone }}</option>
            @endforeach
        </select>
        <span class="hint">Used for dates and scheduled tasks. Your browser's zone is preselected when it is in the list.</span>
        @if ($errors->has('timezone'))
            <p class="field-error">{{ $errors->first('timezone') }}</p>
        @endif

        <input type="hidden" name="behind_cloudflare" value="0">
        <label class="checkbox-row" for="behind_cloudflare">
            <input type="checkbox" id="behind_cloudflare" name="behind_cloudflare" value="1" @checked(($input['behind_cloudflare'] ?? '0') === '1') class="toggle" role="switch">
            <span>Docket is behind Cloudflare. Turn this on when the site's DNS record is proxied (the orange cloud), so Docket sees each visitor's real address. Turned on for you when this page came through Cloudflare; you can change it later in Settings.</span>
        </label>

        <label for="password">Password (minimum 8 characters)</label>
        <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
        @if ($errors->has('password'))
            <p class="field-error">{{ $errors->first('password') }}</p>
        @endif

        <label for="password_confirmation">Confirm password</label>
        <input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password">

        <fieldset class="features">
            <legend>Choose your features</legend>
            <p class="hint">Turn off what you will not use. You can change these later.</p>
            <input type="hidden" name="features_submitted" value="1">
            @foreach ($choices as ['feature' => $feature, 'on' => $on])
                <label class="checkbox-row" for="feature-{{ $feature->value }}">
                    <input type="checkbox" id="feature-{{ $feature->value }}" name="features[{{ $feature->value }}]" value="1" @checked($on) class="toggle" role="switch">
                    <span><strong>{{ $feature->label() }}</strong>. {{ __($feature->description()) }}</span>
                </label>
            @endforeach
        </fieldset>

        <div class="actions">
            <button type="submit" class="button">Install Docket</button>
        </div>
    </form>
@endsection
