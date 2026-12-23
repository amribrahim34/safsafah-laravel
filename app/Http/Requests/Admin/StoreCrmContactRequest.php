<?php

namespace App\Http\Requests\Admin;

use App\Enums\CrmChannelEnum;
use App\Support\EgyptianMobile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCrmContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // A number that cannot be read stays as typed, so the rule below can refuse it.
        if ($this->filled('mobile')) {
            $this->merge(['mobile' => EgyptianMobile::normalize($this->input('mobile')) ?? $this->input('mobile')]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'regex:/^01[0125]\d{8}$/'],
            'channel' => ['required', Rule::enum(CrmChannelEnum::class)],
            'note' => ['required', 'string', 'max:500'],
            'remind_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return ['mobile.regex' => 'أدخل رقم موبايل مصري صحيح.'];
    }
}
