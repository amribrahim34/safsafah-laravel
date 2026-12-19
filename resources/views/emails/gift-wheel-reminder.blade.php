@extends('emails.layout')

@section('title', 'كود خصمك هينتهي قريب')
@section('headline', 'كود خصمك هينتهي قريب')

@section('content')
@php
    // Keep the block form. The one-line directive breaks this template.
    $money = fn ($amount) => number_format((float) $amount, 2) . ' ج.م';
    $firstName = $spin->user?->name ? \Illuminate\Support\Str::of($spin->user->name)->explode(' ')->first() : null;
    $daysText = match (true) {
        $daysLeft === 1 => 'يوم واحد',
        $daysLeft === 2 => 'يومين',
        $daysLeft <= 10 => $daysLeft . ' أيام',
        default => $daysLeft . ' يوم',
    };
@endphp

    <tr>
        <td style="padding:28px 24px 0;">
            <p style="margin:0;font-size:17px;color:#1d2b28;font-weight:700;">أهلاً{{ $firstName ? ' '.$firstName : '' }}،</p>
            <p style="margin:10px 0 0;font-size:14px;color:#3d4d49;line-height:1.9;">
                فاضل <strong style="color:#c0392b;">{{ $daysText }}</strong> بس على انتهاء كود الخصم اللي كسبته من عجلة الحظ. استخدمه دلوقتي قبل ما يضيع منك.
            </p>
        </td>
    </tr>

    {{-- The code --}}
    <tr>
        <td style="padding:20px 24px 0;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eaf4f2;border:2px dashed #237971;border-radius:12px;">
                <tr>
                    <td style="padding:22px 16px;text-align:center;">
                        <p style="margin:0;font-size:14px;color:#237971;font-weight:700;">{{ $spin->prize_label_ar }}</p>
                        <p dir="ltr" style="margin:10px 0;font-family:'Courier New',Courier,monospace;font-size:30px;line-height:1.2;letter-spacing:3px;color:#1d2b28;font-weight:700;">{{ $spin->code }}</p>
                        <p style="margin:0;font-size:13px;color:#5b6b67;">
                            صالح لحد <span dir="ltr" style="font-weight:700;color:#1d2b28;">{{ $spin->expires_at?->timezone('Africa/Cairo')->format('Y-m-d') }}</span>
                            · للاستخدام مرة واحدة
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    <tr>
        <td style="padding:20px 24px 4px;text-align:center;">
            <a href="{{ $shopUrl }}" style="display:block;background:#237971;color:#ffffff;text-decoration:none;font-size:16px;font-weight:700;padding:15px 24px;border-radius:10px;">اشتري دلوقتي واستخدم الكود</a>
            <p style="margin:10px 0 0;font-size:12px;color:#8a9a96;">اكتب الكود في خانة كود الخصم في السلة قبل إتمام الطلب.</p>
        </td>
    </tr>

    {{-- Products waiting in the cart / wishlist --}}
    @if($products->isNotEmpty())
        <tr>
            <td style="padding:24px 24px 0;">
                <p style="margin:0 0 4px;font-size:15px;font-weight:700;color:#1d2b28;">منتجاتك مستنياك</p>
                <p style="margin:0 0 10px;font-size:13px;color:#5b6b67;">منتجات حطيتها في السلة أو المفضلة، والكود هيوفرلك عليها.</p>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;border-top:1px solid #e3ebe9;">
                    @foreach($products as $product)
                        @php
                            $name = $product->name_ar ?: ($product->name_en ?: 'منتج');
                            $image = $product->image_url ?: config('mail.store.frontend_url') . '/safsafah-logo1.png';
                            $url = $productUrl($product);
                            $final = $product->final_price;
                            $onSale = $final < (float) $product->price;
                        @endphp
                        <tr style="border-bottom:1px solid #e3ebe9;">
                            <td width="76" style="padding:14px 0;vertical-align:middle;">
                                <a href="{{ $url }}" style="text-decoration:none;">
                                    <img src="{{ $image }}" alt="{{ \Illuminate\Support\Str::limit($name, 60) }}" width="68" height="68" style="width:68px;height:68px;object-fit:cover;border-radius:8px;border:1px solid #e3ebe9;display:block;background:#f7faf9;">
                                </a>
                            </td>
                            <td style="padding:14px 10px;vertical-align:middle;">
                                <a href="{{ $url }}" style="font-size:13px;color:#1d2b28;line-height:1.5;text-decoration:none;display:block;">{{ \Illuminate\Support\Str::limit($name, 50) }}</a>
                                <p style="margin:5px 0 0;font-size:14px;color:#1d2b28;font-weight:700;">
                                    {{ $money($final) }}
                                    @if($onSale)
                                        <span style="font-size:12px;color:#8a9a96;font-weight:400;text-decoration:line-through;">{{ $money($product->price) }}</span>
                                    @endif
                                </p>
                            </td>
                            <td style="padding:14px 0;vertical-align:middle;text-align:left;white-space:nowrap;">
                                <a href="{{ $url }}" style="display:inline-block;background:#ffffff;color:#237971;border:1px solid #237971;text-decoration:none;font-size:12px;font-weight:700;padding:8px 14px;border-radius:8px;">اطلبه</a>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    @endif

    <tr>
        <td style="padding:24px 24px 28px;text-align:center;">
            <p style="margin:0;font-size:13px;color:#5b6b67;line-height:1.8;">ده تذكير واحد بس. بعد انتهاء الكود مش هنقدر نجدده.</p>
        </td>
    </tr>
@endsection
