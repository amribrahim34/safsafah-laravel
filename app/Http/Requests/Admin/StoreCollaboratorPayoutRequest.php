<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreCollaboratorPayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Leave out to pay every delivered, unpaid commission.
            'commission_ids'   => 'nullable|array|min:1',
            'commission_ids.*' => 'integer|distinct',
            'method'           => 'nullable|string|max:50',
            'reference'        => 'nullable|string|max:255',
            'notes'            => 'nullable|string|max:5000',
            'paid_at'          => 'nullable|date|before_or_equal:now',
        ];
    }
}
