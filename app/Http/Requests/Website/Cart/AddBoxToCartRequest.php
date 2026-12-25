<?php

namespace App\Http\Requests\Website\Cart;

use App\Http\Requests\Concerns\GiftBoxRules;
use Illuminate\Foundation\Http\FormRequest;

class AddBoxToCartRequest extends FormRequest
{
    use GiftBoxRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['boxId' => 'required|integer', ...$this->giftBoxRules()];
    }
}
