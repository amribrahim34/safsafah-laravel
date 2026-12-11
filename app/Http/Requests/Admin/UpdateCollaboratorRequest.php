<?php

namespace App\Http\Requests\Admin;

use App\Enums\CollaboratorStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCollaboratorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status'          => ['sometimes', 'required', Rule::enum(CollaboratorStatusEnum::class)],
            'commission_rate' => 'sometimes|required|numeric|min:0|max:100',
            'notes'           => 'nullable|string|max:5000',
        ];
    }
}
