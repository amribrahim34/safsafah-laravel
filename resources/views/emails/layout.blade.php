@php
    $frontendUrl = config('mail.store.frontend_url');
    $supportAddress = config('mail.store.support_address');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'صفصافة')</title>
</head>
<body dir="rtl" style="margin:0;padding:0;background-color:#f3f6f5;font-family:Tahoma,'Segoe UI',Arial,sans-serif;direction:rtl;text-align:right;">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f3f6f5;padding:24px 0;">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" dir="rtl" style="max-width:600px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e3ebe9;">

                {{-- Header --}}
                <tr>
                    <td style="background-color:#237971;padding:24px 32px;text-align:center;">
                        <a href="{{ $frontendUrl }}" style="text-decoration:none;">
                            <img src="{{ $frontendUrl }}/safsafah-logo1.png" alt="صفصافة" height="48" style="height:48px;border:0;display:inline-block;">
                        </a>
                        @hasSection('headline')
                            <p style="margin:10px 0 0;color:#e6f2ef;font-size:15px;">@yield('headline')</p>
                        @endif
                    </td>
                </tr>

                @yield('content')

                {{-- Footer --}}
                <tr>
                    <td style="background-color:#f7faf9;padding:20px 32px;text-align:center;border-top:1px solid #e3ebe9;">
                        <p style="margin:0;font-size:13px;color:#5b6b67;line-height:1.8;">
                            عندك سؤال؟ راسلنا على
                            <a href="mailto:{{ $supportAddress }}" style="color:#237971;text-decoration:none;">{{ $supportAddress }}</a>
                        </p>
                        <p style="margin:6px 0 0;font-size:12px;color:#8a9a96;">
                            <a href="{{ $frontendUrl }}" style="color:#8a9a96;text-decoration:none;">safsafah.com</a>
                            &nbsp;·&nbsp; &copy; {{ date('Y') }} صفصافة
                        </p>
                    </td>
                </tr>

            </table>
        </td>
    </tr>
</table>

</body>
</html>
