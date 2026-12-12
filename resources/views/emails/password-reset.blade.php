@extends('emails.layout')

@php($en = $lang === 'en')

@section('title', $en ? 'Reset your password' : 'إعادة تعيين كلمة المرور')
@section('headline', $en ? 'Reset your password' : 'إعادة تعيين كلمة المرور')

@section('content')
    <tr>
        <td dir="{{ $en ? 'ltr' : 'rtl' }}" style="padding:28px 32px 0;text-align:{{ $en ? 'left' : 'right' }};">
            @if ($en)
                <p style="margin:0;font-size:17px;color:#1d2b28;font-weight:700;">Hi {{ $user->name }},</p>
                <p style="margin:10px 0 0;font-size:14px;color:#3d4d49;line-height:1.9;">
                    We got a request to reset the password of your Safsafah account. Tap the button below to choose a new one.
                    The link works for {{ $expiresInMinutes }} minutes and only once.
                </p>
            @else
                <p style="margin:0;font-size:17px;color:#1d2b28;font-weight:700;">أهلاً {{ $user->name }}،</p>
                <p style="margin:10px 0 0;font-size:14px;color:#3d4d49;line-height:1.9;">
                    وصلنا طلب لإعادة تعيين كلمة المرور لحسابك في صفصافة. دوس على الزرار اللي تحت واختار كلمة مرور جديدة.
                    الرابط شغال لمدة {{ $expiresInMinutes }} دقيقة ولمرة واحدة بس.
                </p>
            @endif
        </td>
    </tr>

    <tr>
        <td style="padding:24px 32px 8px;text-align:center;">
            <a href="{{ $url }}" style="display:inline-block;background:#237971;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 28px;border-radius:8px;">
                {{ $en ? 'Choose a new password' : 'اختار كلمة مرور جديدة' }}
            </a>
        </td>
    </tr>

    <tr>
        <td dir="{{ $en ? 'ltr' : 'rtl' }}" style="padding:8px 32px 28px;text-align:{{ $en ? 'left' : 'right' }};">
            <p style="margin:0;font-size:13px;color:#5b6b67;line-height:1.8;">
                {{ $en
                    ? "If you didn't ask for this, you can ignore this email. Your password stays the same."
                    : 'لو انت ماطلبتش ده، تجاهل الإيميل ده وكلمة المرور بتاعتك هتفضل زي ما هي.' }}
            </p>
        </td>
    </tr>
@endsection
