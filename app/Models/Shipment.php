<?php

namespace App\Models;

use App\Enums\ShipmentStatusEnum;
use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    protected $fillable = [
        'order_id',
        'provider',
        'status',
        'tracking_number',
        'label_url',
        'cost',
        'cost_currency',
        'cod_amount',
        'weight',
        'pieces',
        'city',
        'address',
        'phone',
        'events',
        'tracked_at',
    ];

    protected $casts = [
        'status' => ShipmentStatusEnum::class,
        'cost' => 'float',
        'cod_amount' => 'float',
        'weight' => 'float',
        'pieces' => 'integer',
        'events' => 'array',
        'tracked_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
