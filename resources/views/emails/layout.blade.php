@php
    $frontendUrl = config('mail.store.frontend_url');
    $supportAddress = config('mail.store.support_address');
    $storeSettings = rescue(fn () => \App\Models\Setting::query()->first(), null, false);
    $contactDigits = fn ($value, $fallback) => preg_replace('/\D+/', '', (string) ($value ?: $fallback));
    $contactMobile = $contactDigits($storeSettings?->mobile, '201061016045');
    $contactWhatsapp = $contactDigits($storeSettings?->whatsapp, $contactMobile);
    $contactEmail = $storeSettings?->email ?: $supportAddress;
    $mobileDisplay = str_starts_with($contactMobile, '20') ? '0' . substr($contactMobile, 2) : $contactMobile;
    $contactButton = 'display:inline-block;margin:4px;padding:10px 16px;border-radius:999px;font-size:13px;font-weight:700;text-decoration:none;';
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

                {{-- Contact --}}
                <tr>
                    <td style="padding:24px 24px 8px;text-align:center;border-top:1px solid #e3ebe9;">
                        <p style="margin:0;font-size:15px;color:#1d2b28;font-weight:700;">عندك أي سؤال أو مشكلة؟ كلمنا</p>
                        <p style="margin:6px 0 12px;font-size:13px;color:#5b6b67;">فريق صفصافة موجود يساعدك</p>
                        <a href="https://wa.me/{{ $contactWhatsapp }}" style="{{ $contactButton }}background-color:#25D366;color:#ffffff;">واتساب</a>
                        <a href="tel:+{{ $contactMobile }}" style="{{ $contactButton }}background-color:#237971;color:#ffffff;">اتصل <span dir="ltr">{{ $mobileDisplay }}</span></a>
                        <a href="mailto:{{ $contactEmail }}" style="{{ $contactButton }}background-color:#ffffff;color:#237971;border:1px solid #237971;">ابعتلنا إيميل</a>
                    </td>
                </tr>

                {{-- Footer --}}
                <tr>
                    <td style="background-color:#f7faf9;padding:16px 32px 20px;text-align:center;">
                        <a href="{{ $frontendUrl }}" style="display:inline-block;margin:0 0 8px;font-size:14px;font-weight:700;color:#237971;text-decoration:none;">زوروا موقعنا: safsafah.com</a>
                        <p style="margin:0;font-size:12px;color:#8a9a96;">
                            <span dir="ltr">{{ $contactEmail }}</span>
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
