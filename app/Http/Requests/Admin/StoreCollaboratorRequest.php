<?php

namespace App\Http\Requests\Admin;

use App\Enums\CollaboratorStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCollaboratorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Promo codes are stored upper-case so "nour10" and "NOUR10" can never both exist. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->requested_code)) {
            $this->merge(['requested_code' => strtoupper(trim($this->requested_code)) ?: null]);
        }
    }

    public function rules(): array
    {
        $social = ['nullable', 'url:http,https', 'max:500'];

        return [
            'user_id'         => ['required', 'integer', Rule::exists('users', 'id'), Rule::unique('collaborators', 'user_id')],
            'status'          => ['nullable', Rule::enum(CollaboratorStatusEnum::class)],
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            'requested_code'  => [
                'nullable', 'string', 'min:3', 'max:30', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('promo_codes', 'code'),
            ],
            'instagram_url'   => $social,
            'tiktok_url'      => $social,
            'facebook_url'    => $social,
            'youtube_url'     => $social,
            'payout_method'   => 'nullable|string|max:50',
            'payout_details'  => 'nullable|string|max:255',
            'notes'           => 'nullable|string|max:5000',
        ];
    }

    public function messages(): array
    {
        return ['user_id.unique' => __('messages.collaborator_user_taken')];
    }

    /** Leave out what was not sent so the column defaults (rate 10) apply. */
    public function validated($key = null, $default = null)
    {
        $data = array_filter(parent::validated(), fn ($value) => $value !== null);

        return $key ? data_get($data, $key, $default) : $data;
    }
}
