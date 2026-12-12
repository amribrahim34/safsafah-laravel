<?php

namespace App\Http\Requests\Website\Auth;

use Illuminate\Foundation\Http\FormRequest;

class GoogleLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The ID token (JWT) that Google Identity Services returns as "credential".
            'credential' => 'required|string|max:4096',
        ];
    }

    public function messages(): array
    {
        return [
            'credential.required' => __('website/auth.google_credential_required'),
        ];
    }
}
