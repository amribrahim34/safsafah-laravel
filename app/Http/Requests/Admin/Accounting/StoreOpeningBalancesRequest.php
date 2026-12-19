<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StoreOpeningBalancesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date'                 => 'required|date',
            'balances'             => 'required|array|min:1|max:100',
            'balances.*.account_id' => 'required|integer|distinct|exists:accounts,id',
            // Signed on the account's normal side: stock 5000 is 5000, an overdraft would be -5000.
            'balances.*.balance'   => 'required|numeric|min:-999999999|max:999999999',
        ];
    }
}
