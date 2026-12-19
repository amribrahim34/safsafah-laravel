<?php

namespace App\Http\Requests\Admin;

use App\Enums\CollaboratorStatusEnum;
use App\Models\Collaborator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCollaboratorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->requested_code)) {
            $this->merge(['requested_code' => strtoupper(trim($this->requested_code)) ?: null]);
        }
    }

    public function rules(): array
    {
        $social = ['nullable', 'url:http,https', 'max:500'];

        // The requested code usually becomes a real promo code later, so keeping it unchanged must stay valid.
        $codeIsNew = $this->requested_code !== Collaborator::whereKey($this->route('collaborator'))->value('requested_code');

        return [
            'status'          => ['sometimes', 'required', Rule::enum(CollaboratorStatusEnum::class)],
            'commission_rate' => 'sometimes|required|numeric|min:0|max:100',
            'requested_code'  => array_filter([
                'nullable', 'string', 'min:3', 'max:30', 'regex:/^[A-Z0-9_-]+$/',
                $codeIsNew ? Rule::unique('promo_codes', 'code') : null,
            ]),
            'instagram_url'   => $social,
            'tiktok_url'      => $social,
            'facebook_url'    => $social,
            'youtube_url'     => $social,
            'payout_method'   => 'nullable|string|max:50',
            'payout_details'  => 'nullable|string|max:255',
            'notes'           => 'nullable|string|max:5000',
        ];
    }
}
