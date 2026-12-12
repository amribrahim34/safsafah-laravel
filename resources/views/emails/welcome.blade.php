@extends('emails.layout')

@section('title', 'أهلاً بيك في صفصافة')
@section('headline', 'أهلاً بيك في صفصافة')

@section('content')
    <tr>
        <td style="padding:28px 32px 0;">
            <p style="margin:0;font-size:17px;color:#1d2b28;font-weight:700;">أهلاً {{ $user->name }}،</p>
            <p style="margin:10px 0 0;font-size:14px;color:#3d4d49;line-height:1.9;">
                مبسوطين إنك انضميت لصفصافة! حسابك جاهز، وتقدر دلوقتي تتابع طلباتك، وتحفظ عناوينك، وتجمع نقاط على كل طلب.
            </p>
            <p style="margin:10px 0 0;font-size:14px;color:#3d4d49;line-height:1.9;">
                لو مش متأكد إيه المناسب لبشرتك، جرّب اختبار البشرة على الموقع وهنرشحلك منتجات تناسبك.
            </p>
        </td>
    </tr>

    <tr>
        <td style="padding:24px 32px 28px;text-align:center;">
            <a href="{{ config('mail.store.frontend_url') }}" style="display:inline-block;background:#237971;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 28px;border-radius:8px;">ابدأ التسوق</a>
        </td>
    </tr>
@endsection
