<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StoreInventoryAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => 'required|integer|exists:products,id',
            // Positive adds stock, negative writes it off.
            'quantity'   => 'required|integer|not_in:0|min:-100000|max:100000',
            'unit_cost'  => 'nullable|numeric|gt:0|max:9999999',
            'date'       => 'required|date|before_or_equal:today',
            'memo'       => 'nullable|string|max:255',
            'expiry_date' => 'nullable|date_format:Y-m-d',
        ];
    }
}
