<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderBox extends Model
{
    protected $fillable = [
        'order_id', 'box_id', 'box_name', 'packaging_price', 'packaging_cost',
        'card_from', 'card_to', 'card_message', 'needed_by', 'ships_to_recipient', 'recipient_phone', 'gift_page_slug',
    ];

    // Never leaves the shop by accident: only admin resources name it explicitly.
    protected $hidden = ['packaging_cost'];

    protected $casts = [
        'packaging_price' => 'float',
        'packaging_cost' => 'float',
        'needed_by' => 'date:Y-m-d',
        'ships_to_recipient' => 'boolean',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function box()
    {
        return $this->belongsTo(Box::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    /** The customer-facing shape, used by the website and the app. */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'boxId' => $this->box_id,
            'nameAr' => $this->box_name,
            'nameEn' => $this->box?->name_en ?: $this->box_name,
            'packagingPrice' => $this->packaging_price,
            'cardFrom' => $this->card_from,
            'cardTo' => $this->card_to,
            'cardMessage' => $this->card_message,
            'neededBy' => $this->needed_by?->format('Y-m-d'),
            'shipsToRecipient' => $this->ships_to_recipient,
            'recipientPhone' => $this->recipient_phone,
        ];
    }
}
