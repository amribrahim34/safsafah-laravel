<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount'               => 'required|numeric|gt:0|max:999999999',
            'paid_from_account_id' => 'required|integer|exists:accounts,id',
            'payment_date'         => 'required|date|before_or_equal:today',
            'reference'            => 'nullable|string|max:255',
        ];
    }
}
