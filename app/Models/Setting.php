<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'facebook',
        'instagram',
        'tiktok',
        'whatsapp',
        'email',
        'mobile',
        'gift_wheel_enabled',
        'gift_packaging_price',
        'gift_packaging_cost',
        'gift_wrapped_image',
        'gift_prepay_details',
    ];

    protected $casts = [
        'gift_wheel_enabled' => 'boolean',
        'gift_wrapped_image' => 'array',
    ];
}
