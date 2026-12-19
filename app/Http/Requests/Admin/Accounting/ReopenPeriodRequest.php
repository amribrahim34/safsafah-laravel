<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class ReopenPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Why a closed month is being opened again: kept in the period's history.
            'note' => 'required|string|min:3|max:500',
        ];
    }
}
