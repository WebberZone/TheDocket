@if ($notices !== [])
{!! __('Assistant connections') !!}

@foreach ($notices as $notice)
- {!! $notice['title'] !!} ({!! $notice['meta'] !!})
  {!! $notice['excerpt'] !!}
  {!! $notice['url'] !!}
@endforeach

@endif
@if ($reminders !== [])
{!! __('Reminders') !!}

@foreach ($reminders as $link)
- {!! $link['title'] !!}{!! $link['meta'] !== '' ? ' ('.$link['meta'].')' : '' !!}
  {!! $link['url'] !!}
@endforeach
@if ($more > 0)

{!! __('and :count more', ['count' => $more]) !!}: {!! route('reminders.index') !!}
@endif

@endif
@if ($picks !== [])
{!! __('To read next') !!}

@foreach ($picks as $link)
- {!! $link['title'] !!}{!! $link['meta'] !== '' ? ' ('.$link['meta'].')' : '' !!}
  {!! $link['url'] !!}
@endforeach

@endif
{!! __('Change or turn off this email:') !!}
@if ($reminders !== [])
{!! route('reminders.index') !!}
@endif
@if ($picks !== [])
{!! route('dashboard') !!}
@endif
@if ($notices !== [])
{!! route('settings.show', 'security') !!}
@endif
