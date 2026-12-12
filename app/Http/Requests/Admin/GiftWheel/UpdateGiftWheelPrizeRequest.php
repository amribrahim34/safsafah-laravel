<?php

namespace App\Http\Requests\Admin\GiftWheel;

class UpdateGiftWheelPrizeRequest extends StoreGiftWheelPrizeRequest
{
    protected function presence(): string
    {
        return 'sometimes';
    }
}
