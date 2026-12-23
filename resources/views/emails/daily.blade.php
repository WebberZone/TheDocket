<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $brand }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:8px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Helvetica,Arial,sans-serif;color:#0f172a;">
                    <tr>
                        <td style="padding:24px 24px 8px;font-size:20px;font-weight:bold;">{{ $brand }}</td>
                    </tr>
                    @foreach ([[__('Reminders'), $reminders], [__('To read next'), $picks]] as [$heading, $links])
                        @if ($links !== [])
                            <tr>
                                <td style="padding:16px 24px 0;font-size:16px;font-weight:bold;">{{ $heading }}</td>
                            </tr>
                            @foreach ($links as $link)
                                <tr>
                                    <td style="padding:10px 24px 0;font-size:15px;line-height:1.5;">
                                        <a href="{{ $link['url'] }}" style="color:#115e59;">{{ $link['title'] }}</a>
                                        @if ($link['meta'] !== '')
                                            <span style="color:#64748b;font-size:13px;">&middot; {{ $link['meta'] }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            @if ($heading === __('Reminders') && $more > 0)
                                <tr>
                                    <td style="padding:10px 24px 0;font-size:14px;"><a href="{{ route('reminders.index') }}" style="color:#115e59;">{{ __('and :count more', ['count' => $more]) }}</a></td>
                                </tr>
                            @endif
                        @endif
                    @endforeach
                    <tr>
                        <td style="padding:24px;font-size:12px;line-height:1.6;color:#64748b;">
                            {{ __('Change or turn off this email:') }}
                            @if ($reminders !== [])
                                <a href="{{ route('reminders.index') }}" style="color:#64748b;">{{ __('Reminders') }}</a>
                            @endif
                            @if ($reminders !== [] && $picks !== [])
                                &middot;
                            @endif
                            @if ($picks !== [])
                                <a href="{{ route('dashboard') }}" style="color:#64748b;">{{ __('Daily digest') }}</a>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
