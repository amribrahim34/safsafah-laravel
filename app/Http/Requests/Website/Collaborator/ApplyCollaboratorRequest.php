<?php

namespace App\Http\Requests\Website\Collaborator;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplyCollaboratorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Promo codes are stored upper-case so "nour10" and "NOUR10" can never both exist. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->requested_code)) {
            $this->merge(['requested_code' => strtoupper(trim($this->requested_code))]);
        }
    }

    public function rules(): array
    {
        $social = ['nullable', 'url:http,https', 'max:500'];

        return [
            // At least one place where the audience can be found.
            'instagram_url' => array_merge(['required_without_all:tiktok_url,facebook_url,youtube_url'], $social),
            'tiktok_url'    => $social,
            'facebook_url'  => $social,
            'youtube_url'   => $social,
            'requested_code' => [
                'nullable', 'string', 'min:3', 'max:30', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('promo_codes', 'code'),
            ],
            'payout_method'  => 'nullable|string|max:50',
            'payout_details' => 'nullable|string|max:255',
        ];
    }
}
