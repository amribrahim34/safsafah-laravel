<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class StoreJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'entry_date'         => 'required|date',
            'memo'               => 'required|string|max:500',
            'lines'              => 'required|array|min:2|max:50',
            'lines.*.account_id' => 'required|integer|exists:accounts,id',
            'lines.*.debit'      => 'nullable|numeric|min:0|max:999999999',
            'lines.*.credit'     => 'nullable|numeric|min:0|max:999999999',
            'lines.*.memo'       => 'nullable|string|max:500',
            'lines.*.dimension'  => 'nullable|string|max:120',
        ];
    }
}
