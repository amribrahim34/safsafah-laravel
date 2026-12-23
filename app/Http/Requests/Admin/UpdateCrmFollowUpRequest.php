<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCrmFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'due_on' => ['required_without:done', 'date_format:Y-m-d'],
            'done' => ['sometimes', 'boolean'],
        ];
    }
}
