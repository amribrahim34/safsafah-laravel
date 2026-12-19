<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expense_date'         => 'required|date|before_or_equal:today',
            'account_id'           => 'required|integer|exists:accounts,id',
            'paid_from_account_id' => 'required|integer|exists:accounts,id',
            'amount'               => 'required|numeric|gt:0|max:999999999',
            'vendor'               => 'nullable|string|max:255',
            'reference'            => 'nullable|string|max:255',
            'campaign'             => 'nullable|string|max:120',
            'notes'                => 'nullable|string|max:5000',
            'attachment'           => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ];
    }
}
