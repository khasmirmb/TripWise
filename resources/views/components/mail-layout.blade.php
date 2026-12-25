{{-- The frame of every email: tables and inline CSS only, no images, because mail programs drop the rest --}}
@props(['title', 'schedule', 'button' => null, 'url' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>{{ $title }}</title>
</head>
<body style="margin: 0; padding: 0; background: #f5f5f2; color: #17181b; font-family: Arial, Helvetica, sans-serif; font-size: 16px; line-height: 1.5;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #f5f5f2;">
<tr><td align="center" style="padding: 24px 12px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 560px; background: #ffffff; border: 2px solid #17181b; border-right-width: 6px; border-bottom-width: 6px;">
        <tr>
            {{-- The vinta stripes --}}
            @foreach (['#d7263d', '#f2b705', '#1b9e5a', '#1769c2', '#e8590c'] as $colour)
            <td width="20%" height="8" bgcolor="{{ $colour }}" style="font-size: 0; line-height: 8px;">&nbsp;</td>
            @endforeach
        </tr>
        <tr><td colspan="5" style="padding: 24px;">
            <p style="margin: 0 0 20px; font-size: 20px; font-weight: bold;"><img src="{{ \App\Models\Setting::logoUrl() }}" width="44" height="44" alt="" style="vertical-align: middle; margin-right: 8px;">{{ config('app.name') }}</p>
            <h1 style="margin: 0 0 16px; font-size: 26px; line-height: 1.2;">{{ $title }}</h1>

            {{ $slot }}

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 20px 0; border-top: 2px solid #17181b; border-bottom: 2px solid #17181b;">
                <tr>
                    <td width="50%" valign="top" style="padding: 14px 12px 14px 0;">
                        <span style="font-size: 14px; color: #55565a;">Leaves {{ $schedule->departure_port }}</span><br>
                        <strong style="font-size: 26px; line-height: 1.3;">{{ $schedule->departsAt()->format('g:i A') }}</strong><br>
                        {{ $schedule->departsAt()->format('D, j M Y') }}
                    </td>
                    <td width="50%" valign="top" style="padding: 14px 0;">
                        <span style="font-size: 14px; color: #55565a;">Arrives {{ $schedule->arrival_port }}</span><br>
                        <strong style="font-size: 26px; line-height: 1.3;">{{ date('g:i A', strtotime($schedule->arrival_time)) }}</strong><br>
                        {{ date('D, j M Y', strtotime($schedule->arrival_date)) }}
                    </td>
                </tr>
            </table>

            {{ $facts ?? '' }}

            @if ($url)
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin: 24px 0;">
                <tr><td bgcolor="#0f766e" style="border: 2px solid #17181b; border-right-width: 5px; border-bottom-width: 5px;">
                    <a href="{{ $url }}" style="display: inline-block; padding: 12px 22px; color: #ffffff; font-weight: bold; text-decoration: none;">{{ $button }}</a>
                </td></tr>
            </table>
            <p style="margin: 0 0 24px; font-size: 14px; color: #55565a;">Button not working? Open this link:<br><a href="{{ $url }}" style="color: #0f766e; word-break: break-all;">{{ $url }}</a></p>
            @endif

            {{ $after ?? '' }}

            <p style="margin: 24px 0 0; font-size: 14px; color: #55565a;">Questions? <a href="{{ route('contact') }}" style="color: #0f766e;">Contact us</a> and give your reference number.</p>
        </td></tr>
    </table>
</td></tr>
</table>
</body>
</html>
