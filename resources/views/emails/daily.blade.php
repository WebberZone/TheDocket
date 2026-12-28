@php
    $font = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Helvetica,Arial,sans-serif;";
    $sections = array_filter([
        ['heading' => __('Assistant connections'), 'color' => '#c2410c', 'links' => $notices, 'more' => 0, 'action' => __('Review connection')],
        ['heading' => __('Reminders'), 'color' => '#c2410c', 'links' => $reminders, 'more' => $more, 'action' => __('Read')],
        ['heading' => __('To read next'), 'color' => '#0f766e', 'links' => $picks, 'more' => 0, 'action' => __('Read')],
    ], fn (array $section): bool => $section['links'] !== []);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $headline }}</title>
    <style>
        @media (prefers-color-scheme: dark) {
            .page { background-color: #0b1220 !important; }
            .card { background-color: #172033 !important; border-color: #2b3850 !important; }
            .title, .title a { color: #f1f5f9 !important; }
            .text { color: #cbd5e1 !important; }
            .quiet, .quiet a { color: #94a3b8 !important; }
        }
        @media (max-width: 480px) {
            .band { padding: 24px 20px !important; }
            .headline { font-size: 22px !important; }
        }
    </style>
</head>
<body class="page" style="margin:0;padding:0;background-color:#f1f5f9;">
    <div style="display:none;max-height:0;overflow:hidden;">{{ implode(' · ', array_column([...$notices, ...$reminders, ...$picks], 'title')) }}</div>
    <table role="presentation" class="page" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;{{ $font }}">
                    <tr>
                        <td class="band" bgcolor="{{ $color }}" style="background-color:{{ $color }};border-radius:14px;padding:28px 32px;">
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="padding-right:10px;"><img src="{{ $icon }}" width="32" height="32" alt="" style="display:block;border:0;border-radius:8px;"></td>
                                    <td style="font-size:16px;font-weight:bold;color:#ffffff;">{{ $brand }}</td>
                                </tr>
                            </table>
                            <h1 class="headline" style="margin:22px 0 0;font-size:26px;line-height:1.25;color:#ffffff;">{{ $headline }}</h1>
                            <p style="margin:6px 0 0;font-size:14px;color:#ffffff;">{{ $date }}</p>
                        </td>
                    </tr>
                    @foreach ($sections as $section)
                        <tr>
                            <td style="padding:28px 4px 0;">
                                <h2 class="title" style="margin:0;border-left:4px solid {{ $section['color'] }};padding-left:10px;font-size:17px;line-height:1.3;color:#0f172a;">{{ $section['heading'] }}</h2>
                            </td>
                        </tr>
                        @foreach ($section['links'] as $link)
                            <tr>
                                <td style="padding-top:12px;">
                                    <table role="presentation" class="card" width="100%" cellpadding="0" cellspacing="0" style="background-color:#ffffff;border:1px solid #e2e8f0;border-radius:12px;">
                                        <tr>
                                            <td style="padding:18px 20px;">
                                                @if ($link['site'] !== '')
                                                    <p class="quiet" style="margin:0 0 4px;font-size:13px;line-height:1.4;color:#64748b;">{{ $link['site'] }}</p>
                                                @endif
                                                <h3 class="title" style="margin:0;font-size:18px;line-height:1.35;"><a href="{{ $link['url'] }}" style="color:#0f172a;text-decoration:none;">{{ $link['title'] }}</a></h3>
                                                @if ($link['excerpt'] !== '')
                                                    <p class="text" style="margin:6px 0 0;font-size:14px;line-height:1.55;color:#475569;">{{ $link['excerpt'] }}</p>
                                                @endif
                                                <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:14px;">
                                                    <tr>
                                                        <td bgcolor="#0f766e" style="background-color:#0f766e;border-radius:8px;"><a href="{{ $link['url'] }}" aria-label="{{ $section['action'] }}: {{ $link['title'] }}" style="display:inline-block;padding:9px 18px;font-size:14px;font-weight:bold;color:#ffffff;text-decoration:none;">{{ $section['action'] }}</a></td>
                                                        @if ($link['meta'] !== '')
                                                            <td class="quiet" style="padding-left:14px;font-size:13px;color:#64748b;">{{ $link['meta'] }}</td>
                                                        @endif
                                                    </tr>
                                                </table>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        @endforeach
                        @if ($section['more'] > 0)
                            <tr>
                                <td class="title" style="padding:14px 4px 0;font-size:14px;"><a href="{{ route('reminders.index') }}" style="color:#0f172a;">{{ __('and :count more', ['count' => $section['more']]) }}</a></td>
                            </tr>
                        @endif
                    @endforeach
                    <tr>
                        <td class="quiet" align="center" style="padding:28px 12px 8px;font-size:12px;line-height:1.6;color:#64748b;">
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
                            @if ($notices !== [])
                                @if ($reminders !== [] || $picks !== []) &middot; @endif
                                <a href="{{ route('settings.show', 'security') }}" style="color:#64748b;">{{ __('Connected assistants') }}</a>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
