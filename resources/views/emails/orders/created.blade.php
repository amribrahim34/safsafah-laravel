@extends('emails.layout')

@section('title', $forAdmin ? 'طلب جديد #' . $order->id : 'تم استلام طلبك #' . $order->id)
@section('headline', $forAdmin ? 'طلب جديد على المتجر' : 'تأكيد الطلب')

@section('content')
    <tr>
        <td style="padding:28px 32px 0;">
            @if($forAdmin)
                <p style="margin:0;font-size:16px;color:#1d2b28;font-weight:700;">وصل طلب جديد رقم #{{ $order->id }}</p>
                <p style="margin:8px 0 0;font-size:14px;color:#3d4d49;line-height:1.8;">
                    العميل: {{ $order->user?->name ?? '—' }}
                    @if($order->user?->mobile)
                        &nbsp;·&nbsp; الموبايل: <span dir="ltr">{{ $order->user->mobile }}</span>
                    @endif
                </p>
            @else
                <p style="margin:0;font-size:17px;color:#1d2b28;font-weight:700;">أهلاً {{ $order->user?->name ?? '' }}،</p>
                <p style="margin:10px 0 0;font-size:14px;color:#3d4d49;line-height:1.9;">
                    شكراً لطلبك من صفصافة! استلمنا طلبك وهنتواصل معاك لتأكيده، وهنبعتلك رسالة تانية لما يتشحن.
                </p>
            @endif
        </td>
    </tr>

    @include('emails.orders._summary')

    <tr><td style="padding:0 0 28px;"></td></tr>
@endsection
