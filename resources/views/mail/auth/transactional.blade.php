<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $content['title'] }}</title>
</head>
<body style="margin:0;padding:0;background:#EDF0F6;color:#26324A;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#EDF0F6" style="background:#EDF0F6;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <!--[if mso]><table role="presentation" width="600" align="center"><tr><td><![endif]-->
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#FFFFFF" style="max-width:600px;table-layout:fixed;background:#FFFFFF;">
                <tr>
                    <td>
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                            <tr>
                                <td width="50%" height="5" bgcolor="#3156A3" style="height:5px;font-size:0;line-height:0;">&nbsp;</td>
                                <td width="50%" height="5" bgcolor="#8050C7" style="height:5px;font-size:0;line-height:0;">&nbsp;</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:25px 20px 21px;border-bottom:1px solid #E0E5F0;">
                        @php($logoPath = public_path('images/comunidad-laser-simbolo.png'))
                        @if (is_readable($logoPath))
                            <img src="{{ $message->embed($logoPath) }}" width="80" height="80" alt="" style="display:block;margin:0 auto 10px;border:0;">
                        @endif
                        <p style="margin:0;font-size:26px;line-height:32px;font-weight:bold;">
                            <span style="color:#3156A3;">{{ str($common['brand'])->before(' ') }}</span>
                            <span style="color:#8050C7;">{{ str($common['brand'])->after(' ') }}</span>
                        </p>
                        <p style="margin:8px 0 0;color:#4B5871;font-size:14px;line-height:21px;">{{ $common['tagline'] }}</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:25px 24px 24px;font-size:16px;line-height:24px;">
                        <h1 style="margin:0 0 7px;color:#3156A3;font-size:27px;line-height:33px;text-align:center;">{{ $content['title'] }}</h1>
                        <p style="margin:0 0 24px;color:#4B5871;text-align:center;">{{ $content['subtitle'] }}</p>
                        <p style="margin:0 0 12px;font-weight:bold;">{{ $greeting }}</p>
                        @foreach ($content['paragraphs'] as $paragraph)
                            <p style="margin:0 0 12px;">{{ $paragraph }}</p>
                        @endforeach

                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                            <tr>
                                <td align="center" style="padding:12px 0 24px;">
                                    <table role="presentation" align="center" cellspacing="0" cellpadding="0" border="0">
                                        <tr>
                                            <td align="center" bgcolor="#8050C7" style="border-radius:8px;">
                                                <a href="{{ $actionUrl }}" style="display:inline-block;border:12px solid #8050C7;border-left-width:24px;border-right-width:24px;border-radius:8px;background:#8050C7;color:#FFFFFF;font-size:16px;line-height:24px;font-weight:bold;text-decoration:none;">{{ $actionText }}</a>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>

                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                            <tr>
                                <td bgcolor="#F5F3FA" style="padding:14px 16px;border-left:3px solid #8050C7;background:#F5F3FA;font-size:14px;line-height:21px;">
                                    <p style="margin:0 0 4px;color:#3156A3;font-weight:bold;">{{ $common['security_title'] }}</p>
                                    <p style="margin:0;">{{ $expiration }} {{ $content['notice'] }}</p>
                                </td>
                            </tr>
                        </table>

                        <p style="margin:20px 0 0;">{{ $common['farewell'] }}<br><strong>{{ $common['signature'] }}</strong></p>
                    </td>
                </tr>
                <tr>
                    <td bgcolor="#F8F9FC" style="padding:16px 24px;border-top:1px solid #E0E5F0;background:#F8F9FC;color:#4B5871;font-size:13px;line-height:19px;">
                        <p style="margin:0 0 4px;">{{ $common['alternative'] }}</p>
                        <a href="{{ $actionUrl }}" style="color:#3156A3;overflow-wrap:anywhere;word-break:break-all;">{{ $actionUrl }}</a>
                        <p style="margin:12px 0 0;">{{ $common['footer'] }}</p>
                    </td>
                </tr>
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td>
    </tr>
</table>
</body>
</html>
