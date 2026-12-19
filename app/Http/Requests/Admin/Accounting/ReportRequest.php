<?php

namespace App\Http\Requests\Admin\Accounting;

use Illuminate\Foundation\Http\FormRequest;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'as_of'      => 'nullable|date',
            'from'       => 'nullable|date',
            'to'         => 'nullable|date|after_or_equal:from',
            'account_id' => 'nullable|integer|exists:accounts,id',
            'compare'    => 'nullable|boolean',
            'format'     => 'nullable|in:json,xlsx,pdf',
        ];
    }

    public function asOf(): string
    {
        return $this->date('as_of')?->toDateString() ?? now()->toDateString();
    }

    public function from(): string
    {
        return $this->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString();
    }

    public function to(): string
    {
        return $this->date('to')?->toDateString() ?? now()->toDateString();
    }

    public function outputFormat(): string
    {
        return $this->input('format', 'json');
    }
}
