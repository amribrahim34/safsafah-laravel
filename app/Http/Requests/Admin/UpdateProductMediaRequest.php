<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'alt_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'alt_en' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'alt_ar.string' => __('messages.product_media_alt_string'),
            'alt_ar.max' => __('messages.product_media_alt_max'),
            'alt_en.string' => __('messages.product_media_alt_string'),
            'alt_en.max' => __('messages.product_media_alt_max'),
        ];
    }
}
