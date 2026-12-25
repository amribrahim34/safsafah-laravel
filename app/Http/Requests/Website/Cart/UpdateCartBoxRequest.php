<?php

namespace App\Http\Requests\Website\Cart;

use App\Http\Requests\Concerns\GiftBoxRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCartBoxRequest extends FormRequest
{
    use GiftBoxRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->giftBoxRules(partial: true);
    }
}
