<?php

namespace App\Http\Requests\Admin\Shipping;

use App\Services\Shipping\ShippingManager;
use Illuminate\Validation\Rule;

class BookShipmentRequest extends QuoteShipmentRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'provider' => ['required', Rule::in(app(ShippingManager::class)->keys())],
        ];
    }
}
