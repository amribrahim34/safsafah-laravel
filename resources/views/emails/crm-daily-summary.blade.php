@extends('emails.layout')

@section('title', 'متابعة النهارده')
@section('headline', 'متابعة النهارده')

@section('content')
    <tr>
        <td style="padding:24px 24px 0;font-size:14px;color:#3d4d49;line-height:1.9;">
            @if($orders->isNotEmpty())
                <p style="margin:0;font-weight:700;color:#1d2b28;">طلبات مستنية ({{ $orders->count() }})</p>
                @foreach($orders->take(20) as $order)
                    <p style="margin:0;">#{{ $order->id }} · {{ $order->address?->name ?: ($order->user?->name ?: 'عميل') }}</p>
                @endforeach
            @endif

            @if($reminders->isNotEmpty())
                <p style="margin:16px 0 0;font-weight:700;color:#1d2b28;">تذكيرات ({{ $reminders->count() }})</p>
                @foreach($reminders->take(20) as $reminder)
                    {{-- A note is free text: anything long enough to be a phone number stays out of the inbox. --}}
                    <p style="margin:0;">{{ $reminder->contact->name }}{{ $reminder->note ? ' · '.preg_replace('/\+?\p{Nd}(?:[\s-]?\p{Nd}){6,}/u', '…', $reminder->note) : '' }}</p>
                @endforeach
            @endif
        </td>
    </tr>
    <tr>
        <td style="padding:20px 24px 28px;text-align:center;">
            <a href="{{ $url }}" style="display:block;background:#237971;color:#ffffff;text-decoration:none;font-size:16px;font-weight:700;padding:15px 24px;border-radius:10px;">افتح المتابعة</a>
        </td>
    </tr>
@endsection
