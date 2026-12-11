<?php

namespace App\Http\Requests\Admin;

use App\Enums\CollaboratorStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetCollaboratorsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => 'nullable|string|max:255',
            'status' => ['nullable', Rule::enum(CollaboratorStatusEnum::class)],
        ];
    }
}
