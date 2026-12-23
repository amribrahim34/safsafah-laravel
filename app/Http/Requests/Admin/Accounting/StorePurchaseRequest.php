<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'supplier_id'             => 'required|integer|exists:suppliers,id',
            'purchase_date'           => 'required|date|before_or_equal:today',
            'invoice_number'          => 'nullable|string|max:255',
            // Leave out when the bill is on credit and will be paid later.
            'paid_from_account_id'    => 'nullable|integer|exists:accounts,id',
            'notes'                   => 'nullable|string|max:5000',
            'attachment'              => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            'lines'                   => 'required|array|min:1|max:100',
            'lines.*.product_id'      => 'required|integer|exists:products,id',
            'lines.*.quantity'        => 'required|integer|min:1|max:100000',
            'lines.*.unit_cost'       => 'required|numeric|gt:0|max:9999999',
            'lines.*.allocation'      => 'nullable|in:STOCK,ORDER',
            'lines.*.order_id'        => 'nullable|integer',
            'lines.*.expiry_date'     => 'nullable|date_format:Y-m-d',
        ];
    }
}
