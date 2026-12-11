<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductSupplierPriceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => [
                'required',
                'integer',
                'exists:suppliers,id',
                Rule::unique('product_supplier_prices', 'supplier_id')
                    ->where('product_id', $this->route('product')),
            ],
            'price' => 'required|numeric|min:0',
            'is_available' => 'sometimes|boolean',
            'last_checked_at' => 'nullable|date',
        ];
    }

    public function messages(): array
    {
        return [
            'supplier_id.unique' => __('messages.supplier_price_already_exists'),
        ];
    }
}
