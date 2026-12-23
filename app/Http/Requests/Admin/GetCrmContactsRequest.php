<?php

namespace App\Http\Requests\Admin;

use App\Services\Crm\CrmCustomerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetCrmContactsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'filter' => ['nullable', Rule::in(CrmCustomerService::FILTERS)],
        ];
    }
}
