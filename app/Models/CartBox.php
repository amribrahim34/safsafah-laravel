<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CartBox extends Model
{
    protected $fillable = [
        'cart_id', 'box_id', 'card_from', 'card_to', 'card_message',
        'needed_by', 'ships_to_recipient', 'recipient_phone', 'gift_page_slug',
    ];

    protected $casts = [
        'needed_by' => 'date:Y-m-d',
        'ships_to_recipient' => 'boolean',
    ];

    public function box()
    {
        return $this->belongsTo(Box::class);
    }

    /** The shape an order request uses for a box, so cart boxes and requested boxes are read the same way. */
    public function toOrderInput(): array
    {
        return [
            'boxId' => $this->box_id,
            'cardFrom' => $this->card_from,
            'cardTo' => $this->card_to,
            'cardMessage' => $this->card_message,
            'neededBy' => $this->needed_by->format('Y-m-d'),
            'shipsToRecipient' => $this->ships_to_recipient,
            'recipientPhone' => $this->recipient_phone,
            'giftPageSlug' => $this->gift_page_slug,
        ];
    }
}
