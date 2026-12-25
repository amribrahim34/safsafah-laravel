<?php

namespace App\Http\Requests\Website\Order;

use App\Http\Requests\Concerns\GiftBoxRules;
use Illuminate\Foundation\Http\FormRequest;

class GuestQuoteRequest extends FormRequest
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
            'promoCode'          => 'required|string|max:50',
            'items'              => 'required_without:boxes|array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.quantity'   => 'required|integer|min:1',
        ];
    }
}
