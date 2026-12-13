<?php

return [
    'unknown_provider' => 'شركة الشحن دي مش متاحة.',
    'not_configured' => 'بيانات حساب :provider مش متظبطة على السيرفر.',
    'shipper_missing' => 'بيانات الاستلام (الاسم والموبايل والعنوان والمدينة SHIPPER_*) مش متظبطة على السيرفر.',
    'unreachable' => 'تعذر الاتصال بـ :provider. حاول تاني بعد شوية.',
    'unreadable' => 'رد :provider غير متوقع. راجع حسابك عند :provider قبل ما تحاول تاني.',
    'no_rate' => ':provider مرجعتش سعر للشحنة دي.',
    'order_not_shippable' => 'الطلب في الحالة دي مينفعش يتشحن.',
    'already_booked' => 'الطلب ده ليه شحنة بالفعل.',
    'no_shipment' => 'الطلب ده ملوش شحنة.',
    'booking_in_progress' => 'الحجز لسه شغال. استنى دقيقتين.',
    'discarded' => 'تم حذف سجل الشحنة.',
    'attributes' => [
        'recipient_name' => 'اسم المستلم',
        'phone' => 'الموبايل',
        'address' => 'العنوان',
        'city' => 'المدينة',
        'weight' => 'الوزن',
        'pieces' => 'عدد الطرود',
        'cod_amount' => 'مبلغ التحصيل',
        'provider' => 'شركة الشحن',
    ],
];
