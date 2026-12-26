<?php

namespace App\Http\Resources\Website;

use App\Models\CartBox;

/** A box waiting in the cart: its card, what is inside and what it costs today. */
final class CartBoxPresenter
{
    public static function present(CartBox $cartBox, float $defaultPackaging): array
    {
        $box = BoxResource::make($cartBox->box)->withPackaging($defaultPackaging)->resolve();

        return [
            'id' => $cartBox->id,
            'box' => $box,
            'cardFrom' => $cartBox->card_from,
            'cardTo' => $cartBox->card_to,
            'cardMessage' => $cartBox->card_message,
            'neededBy' => $cartBox->needed_by->format('Y-m-d'),
            'shipsToRecipient' => $cartBox->ships_to_recipient,
            'recipientPhone' => $cartBox->recipient_phone,
            'giftPageSlug' => $cartBox->gift_page_slug,
        ];
    }
}
