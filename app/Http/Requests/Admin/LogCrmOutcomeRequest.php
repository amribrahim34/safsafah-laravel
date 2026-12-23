<?php

namespace App\Http\Requests\Admin;

use App\Enums\CrmOutcomeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LogCrmOutcomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'outcome' => ['required', Rule::enum(CrmOutcomeEnum::class)],
            'note' => ['required_if:outcome,NOTE', 'nullable', 'string', 'max:500'],
            'next_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
