<?php

namespace App\Http\Requests\Website\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => 'required_without:mobile|nullable|email|max:255',
            'mobile' => 'required_without:email|nullable|string|max:30',
            'locale' => 'nullable|in:ar,en',
        ];
    }

    public function messages(): array
    {
        return [
            'email.required_without' => __('website/auth.email_required_without'),
            'mobile.required_without' => __('website/auth.mobile_required_without'),
            'email.email' => __('website/auth.email_invalid'),
        ];
    }
}
