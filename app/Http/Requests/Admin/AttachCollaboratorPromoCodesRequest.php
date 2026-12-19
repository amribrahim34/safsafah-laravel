<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AttachCollaboratorPromoCodesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'promo_code_ids'   => 'required|array|min:1|max:100',
            'promo_code_ids.*' => 'integer|distinct|exists:promo_codes,id',
        ];
    }
}
