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
    ];

    protected $casts = [
        'gift_wheel_enabled' => 'boolean',
    ];
}
