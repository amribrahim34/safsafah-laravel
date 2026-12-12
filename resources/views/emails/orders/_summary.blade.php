{{-- Order items, totals, payment method and delivery address. Expects $order and $paymentLabel. --}}
@php($money = fn ($amount) => number_format((float) $amount, 2) . ' ج.م')

<tr>
    <td style="padding:24px 32px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f7faf9;border-radius:8px;border:1px solid #e3ebe9;">
            <tr>
                <td style="padding:14px 18px;" width="50%">
                    <p style="margin:0;font-size:12px;color:#8a9a96;">رقم الطلب</p>
                    <p style="margin:4px 0 0;font-size:16px;color:#1d2b28;font-weight:700;">#{{ $order->id }}</p>
                </td>
                <td style="padding:14px 18px;" width="50%">
                    <p style="margin:0;font-size:12px;color:#8a9a96;">تاريخ الطلب</p>
                    <p style="margin:4px 0 0;font-size:15px;color:#1d2b28;font-weight:600;" dir="ltr">{{ $order->created_at?->timezone('Africa/Cairo')->format('Y-m-d') }}</p>
                </td>
            </tr>
        </table>
    </td>
</tr>

<tr>
    <td style="padding:24px 32px 0;">
        <p style="margin:0 0 10px;font-size:15px;font-weight:700;color:#1d2b28;">المنتجات</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
            <tr style="background-color:#237971;">
                <th style="padding:10px 12px;text-align:right;font-size:12px;color:#ffffff;font-weight:600;">المنتج</th>
                <th style="padding:10px 12px;text-align:center;font-size:12px;color:#ffffff;font-weight:600;" width="50">الكمية</th>
                <th style="padding:10px 12px;text-align:left;font-size:12px;color:#ffffff;font-weight:600;" width="110">الإجمالي</th>
            </tr>
            @foreach($order->items as $index => $item)
                <tr style="background-color:{{ $index % 2 === 0 ? '#ffffff' : '#f7faf9' }};border-bottom:1px solid #e3ebe9;">
                    <td style="padding:12px;font-size:14px;color:#1d2b28;">
                        {{ $item->product?->name_ar ?: ($item->product?->name_en ?: 'منتج') }}
                        <br><span style="font-size:12px;color:#8a9a96;">{{ $money($item->unit_price) }} للقطعة</span>
                    </td>
                    <td style="padding:12px;text-align:center;font-size:14px;color:#3d4d49;">{{ $item->quantity }}</td>
                    <td style="padding:12px;text-align:left;font-size:14px;color:#1d2b28;font-weight:600;white-space:nowrap;">{{ $money($item->total) }}</td>
                </tr>
            @endforeach
        </table>
    </td>
</tr>

<tr>
    <td style="padding:16px 32px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:2px solid #e3ebe9;">
            <tr>
                <td style="padding:8px 0;font-size:14px;color:#5b6b67;">المجموع الفرعي</td>
                <td style="padding:8px 0;font-size:14px;color:#1d2b28;text-align:left;white-space:nowrap;">{{ $money($order->subtotal) }}</td>
            </tr>
            <tr>
                <td style="padding:4px 0;font-size:14px;color:#5b6b67;">الشحن</td>
                <td style="padding:4px 0;font-size:14px;color:#1d2b28;text-align:left;white-space:nowrap;">{{ (float) $order->shipping > 0 ? $money($order->shipping) : 'مجاني' }}</td>
            </tr>
            @if((float) $order->tax > 0)
                <tr>
                    <td style="padding:4px 0;font-size:14px;color:#5b6b67;">الضريبة</td>
                    <td style="padding:4px 0;font-size:14px;color:#1d2b28;text-align:left;white-space:nowrap;">{{ $money($order->tax) }}</td>
                </tr>
            @endif
            @if((float) $order->discount > 0)
                <tr>
                    <td style="padding:4px 0;font-size:14px;color:#237971;">الخصم</td>
                    <td style="padding:4px 0;font-size:14px;color:#237971;text-align:left;white-space:nowrap;">- {{ $money($order->discount) }}</td>
                </tr>
            @endif
            <tr>
                <td style="padding:10px 0 4px;font-size:17px;color:#1d2b28;font-weight:700;border-top:2px solid #237971;">الإجمالي</td>
                <td style="padding:10px 0 4px;font-size:17px;color:#1d2b28;font-weight:700;text-align:left;white-space:nowrap;border-top:2px solid #237971;">{{ $money($order->total) }}</td>
            </tr>
            @if($paymentLabel)
                <tr>
                    <td style="padding:6px 0 0;font-size:14px;color:#5b6b67;">طريقة الدفع</td>
                    <td style="padding:6px 0 0;font-size:14px;color:#1d2b28;text-align:left;">{{ $paymentLabel }}</td>
                </tr>
            @endif
        </table>
    </td>
</tr>

@if($order->address)
    <tr>
        <td style="padding:24px 32px 0;">
            <p style="margin:0 0 10px;font-size:15px;font-weight:700;color:#1d2b28;">عنوان التوصيل</p>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f7faf9;border-radius:8px;border:1px solid #e3ebe9;">
                <tr>
                    <td style="padding:14px 18px;">
                        <p style="margin:0;font-size:14px;color:#1d2b28;font-weight:600;">{{ $order->address->name }}</p>
                        @if($order->address->details)
                            <p style="margin:6px 0 0;font-size:14px;color:#3d4d49;line-height:1.7;">{{ $order->address->details }}</p>
                        @endif
                        @if($order->address->notes)
                            <p style="margin:6px 0 0;font-size:13px;color:#8a9a96;">ملاحظات: {{ $order->address->notes }}</p>
                        @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
@endif
