<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StoreOpeningStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_id' => 'required|integer|exists:products,id',
            'quantity'   => 'required|integer|min:1|max:100000',
            'unit_cost'  => 'required|numeric|gt:0|max:9999999',
            'expiry_date' => 'nullable|date_format:Y-m-d',
        ];
    }
}
