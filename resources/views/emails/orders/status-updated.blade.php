@extends('emails.layout')

@section('title', 'تحديث على طلبك #' . $order->id)
@section('headline', 'تحديث حالة الطلب')

@section('content')
    <tr>
        <td style="padding:28px 32px 0;">
            <p style="margin:0;font-size:17px;color:#1d2b28;font-weight:700;">أهلاً {{ $order->user?->name ?? '' }}،</p>
            <p style="margin:10px 0 0;font-size:14px;color:#3d4d49;line-height:1.9;">{{ $statusMessage }}</p>
        </td>
    </tr>

    <tr>
        <td style="padding:20px 32px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f7faf9;border-radius:8px;border:1px solid #e3ebe9;">
                <tr>
                    <td style="padding:14px 18px;" width="50%">
                        <p style="margin:0;font-size:12px;color:#8a9a96;">رقم الطلب</p>
                        <p style="margin:4px 0 0;font-size:16px;color:#1d2b28;font-weight:700;">#{{ $order->id }}</p>
                    </td>
                    <td style="padding:14px 18px;" width="50%">
                        <p style="margin:0;font-size:12px;color:#8a9a96;">الحالة</p>
                        <p style="margin:4px 0 0;font-size:15px;color:#237971;font-weight:700;">{{ $statusLabel }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    <tr>
        <td style="padding:24px 32px 28px;text-align:center;">
            <a href="{{ config('mail.store.frontend_url') }}" style="display:inline-block;background:#237971;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;padding:12px 28px;border-radius:8px;">زور صفصافة</a>
        </td>
    </tr>
@endsection
