<?php

namespace App\Http\Requests\Website\Collaborator;

use App\Enums\CollaboratorCommissionStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shared by the website and admin commission lists and the stats endpoint. */
class CollaboratorListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'month'  => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', Rule::enum(CollaboratorCommissionStatusEnum::class)],
            'delivered' => ['nullable', 'boolean'],
            'size'   => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
