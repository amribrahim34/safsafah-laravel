<?php

namespace App\Http\Requests\App\Device;

use Illuminate\Foundation\Http\FormRequest;

class RegisterDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:20', 'max:255'],
            'platform' => ['nullable', 'string', 'in:android,ios,web'],
            'locale' => ['nullable', 'string', 'in:ar,en'],
            'app_version' => ['nullable', 'string', 'max:50'],
        ];
    }
}
