<?php

namespace App\Http\Requests\Website\Order;

use App\Http\Requests\Concerns\GiftBoxRules;
use Illuminate\Foundation\Http\FormRequest;

class GuestOrderRequest extends FormRequest
{
    use GiftBoxRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            ...$this->orderBoxRules(),
            'customerName'       => 'required|string|max:255',
            'customerMobile'     => 'required|string|max:20',
            'customerAddress'    => 'required|string',
            'latitude'           => 'nullable|numeric',
            'longitude'          => 'nullable|numeric',
            'deliveryNotes'      => 'nullable|string',
            'promoCode'          => 'nullable|string|max:50',
            'paymentType'        => 'required|string|in:CASH_ON_DELIVERY,ONLINE',
            'items'              => 'required_without:boxes|array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity'   => 'required|integer|min:1',
        ];
    }
}
