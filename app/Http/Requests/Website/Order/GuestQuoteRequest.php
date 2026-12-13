<?php

namespace App\Http\Requests\Website\Order;

use Illuminate\Foundation\Http\FormRequest;

class GuestQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'promoCode'          => 'required|string|max:50',
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity'   => 'required|integer|min:1',
        ];
    }
}
