<?php

namespace App\Http\Requests\Admin\GiftWheel;

use Illuminate\Foundation\Http\FormRequest;

class GetGiftWheelSpinsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'prize_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:255'],
            'won' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
