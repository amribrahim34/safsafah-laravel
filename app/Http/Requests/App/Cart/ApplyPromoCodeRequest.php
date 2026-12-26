<?php

namespace App\Http\Requests\App\Cart;

use Illuminate\Foundation\Http\FormRequest;

class ApplyPromoCodeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that Apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => 'required|exists:promo_codes,code',
            'boxes' => 'sometimes|array|max:20',
            'boxes.*.boxId' => 'required|integer',
        ];
    }

    public function messages(): array
    {
        return ['code.exists' => __('website/promo.unknown')];
    }
}
