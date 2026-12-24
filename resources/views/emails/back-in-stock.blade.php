<!DOCTYPE html>
<html lang="{{ $en ? 'en' : 'ar' }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $en ? 'Back in stock' : 'رجع متوفر' }}</title>
</head>
<body style="margin:0;padding:24px 0;background-color:#f3f6f5;font-family:Tahoma,'Segoe UI',Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e3ebe9;text-align:center;">
                <tr>
                    <td style="background-color:#237971;padding:24px;color:#ffffff;font-size:18px;font-weight:700;">
                        {{ $en ? 'Back in stock' : 'رجع متوفر' }}
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px;">
                        @if($image)
                            <img src="{{ $image }}" alt="{{ $name }}" width="200" style="width:200px;max-width:100%;border-radius:10px;border:0;">
                        @endif
                        <p style="font-size:16px;color:#1d2b28;font-weight:700;">{{ $name }}</p>
                        <p style="font-size:14px;color:#3d4d49;">{{ $en ? 'You asked us to tell you. It is available now.' : 'طلبت نبلغك، وهو متوفر دلوقتي.' }}</p>
                        <a href="{{ $url }}" style="display:inline-block;background:#237971;color:#ffffff;text-decoration:none;font-size:15px;font-weight:700;padding:13px 28px;border-radius:10px;">{{ $en ? 'View the product' : 'شوف المنتج' }}</a>
                        <p style="margin-top:20px;font-size:12px;color:#8a9a96;">{{ $en ? 'Safsafah · safsafah.com' : 'صفصافة · safsafah.com' }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
