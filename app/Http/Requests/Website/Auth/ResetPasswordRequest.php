<?php

namespace App\Http\Requests\Website\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:6|max:255|confirmed',
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => __('website/auth.password_required'),
            'password.min' => __('website/auth.password_min'),
            'password.confirmed' => __('website/auth.password_confirmation_mismatch'),
            'email.email' => __('website/auth.email_invalid'),
        ];
    }
}
