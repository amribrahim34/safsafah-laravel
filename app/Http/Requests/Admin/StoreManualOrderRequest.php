<?php

namespace App\Http\Requests\Admin;

use App\Support\EgyptianMobile;

class StoreManualOrderRequest extends ManualOrderQuoteRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['mobile' => EgyptianMobile::normalize($this->input('mobile'))]);
    }

    public function rules(): array
    {
        return parent::rules() + [
            'mobile' => ['required', 'string'],
            'name' => ['required', 'string', 'max:255'],
            'address_id' => ['nullable', 'integer'],
            'address' => ['required_without:address_id', 'nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'payment_method' => ['required', 'in:CASH_ON_DELIVERY,ONLINE'],
            'crm_contact_id' => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return ['mobile.required' => 'أدخل رقم موبايل مصري صحيح.'];
    }
}
