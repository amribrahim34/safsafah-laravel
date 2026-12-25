{{-- Order items, totals, payment method and delivery address. Expects $order and $paymentLabel. --}}
@php
    // Keep the block form. The one-line directive breaks this template.
    $money = fn ($amount) => number_format((float) $amount, 2) . ' ج.م';
    $giftBoxes = \App\Support\GiftBoxes::ready() ? $order->boxes : collect();
    $prepay = $giftBoxes->contains('ships_to_recipient', true) && $order->payment?->payment_status !== 'PAID'
        ? \App\Support\GiftBoxes::settings()['prepay_details']
        : null;
@endphp

<tr>
    <td style="padding:24px 20px 0;">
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
    <td style="padding:24px 20px 0;">
        <p style="margin:0 0 10px;font-size:15px;font-weight:700;color:#1d2b28;">المنتجات</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;border-top:1px solid #e3ebe9;">
            @foreach($order->items as $item)
                @php
                    $itemName = $item->product?->name_ar ?: ($item->product?->name_en ?: 'منتج');
                    $itemImage = $item->product?->image_url ?: config('mail.store.frontend_url') . '/safsafah-logo1.png';
                @endphp
                <tr style="border-bottom:1px solid #e3ebe9;">
                    <td width="72" style="padding:12px 0;vertical-align:middle;">
                        <img src="{{ $itemImage }}" alt="{{ \Illuminate\Support\Str::limit($itemName, 60) }}" width="64" height="64" style="width:64px;height:64px;object-fit:cover;border-radius:8px;border:1px solid #e3ebe9;display:block;background:#f7faf9;">
                    </td>
                    <td style="padding:12px 10px;vertical-align:middle;">
                        <p style="margin:0;font-size:13px;color:#1d2b28;line-height:1.5;">{{ \Illuminate\Support\Str::limit($itemName, 38) }}</p>
                        <p style="margin:4px 0 0;font-size:12px;color:#8a9a96;"><span dir="ltr">{{ $item->quantity }} ×</span> {{ $money($item->unit_price) }}</p>
                    </td>
                    <td style="padding:12px 0;vertical-align:middle;text-align:left;font-size:14px;color:#1d2b28;font-weight:700;white-space:nowrap;">{{ $money($item->total) }}</td>
                </tr>
            @endforeach
        </table>
    </td>
</tr>

<tr>
    <td style="padding:16px 20px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:2px solid #e3ebe9;">
            <tr>
                <td style="padding:8px 0;font-size:14px;color:#5b6b67;">المجموع الفرعي</td>
                <td style="padding:8px 0;font-size:14px;color:#1d2b28;text-align:left;white-space:nowrap;">{{ $money($order->subtotal) }}</td>
            </tr>
            <tr>
                <td style="padding:4px 0;font-size:14px;color:#5b6b67;">الشحن</td>
                <td style="padding:4px 0;font-size:14px;color:#1d2b28;text-align:left;white-space:nowrap;">{{ (float) $order->shipping > 0 ? $money($order->shipping) : 'مجاني' }}</td>
            </tr>
            @if($giftBoxes->isNotEmpty())
                <tr>
                    <td style="padding:4px 0;font-size:14px;color:#5b6b67;">تغليف الهدية</td>
                    <td style="padding:4px 0;font-size:14px;color:#1d2b28;text-align:left;white-space:nowrap;">{{ $money($giftBoxes->sum('packaging_price')) }}</td>
                </tr>
            @endif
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

@foreach($giftBoxes as $gift)
    <tr>
        <td style="padding:24px 20px 0;">
            <p style="margin:0 0 10px;font-size:15px;font-weight:700;color:#1d2b28;">{{ $gift->box_name }}</p>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#faf7f2;border-radius:8px;border:1px solid #e3ebe9;">
                <tr>
                    <td style="padding:14px 18px;font-size:14px;color:#1d2b28;line-height:1.9;">
                        إلى: {{ $gift->card_to }}<br>
                        {{ $gift->card_message }}<br>
                        من: {{ $gift->card_from }}<br>
                        <span style="color:#5b6b67;">هنوصلها قبل <span dir="ltr">{{ $gift->needed_by?->format('Y-m-d') }}</span></span>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
@endforeach

@if($prepay)
    <tr>
        <td style="padding:24px 20px 0;">
            <p style="margin:0 0 6px;font-size:15px;font-weight:700;color:#1d2b28;">ابعت التحويل عشان نشحن الهدية</p>
            <p style="margin:0;font-size:14px;color:#3d4d49;line-height:1.9;white-space:pre-line;">{{ $prepay }}</p>
        </td>
    </tr>
@endif

@if($order->address)
    <tr>
        <td style="padding:24px 20px 0;">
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
