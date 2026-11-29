<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UploadBlogImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:3072',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required' => 'Image file is required.',
            'image.file' => 'Uploaded payload must be a valid file.',
            'image.mimes' => 'Image must be a JPG, PNG, or WebP file.',
            'image.mimetypes' => 'Image must be a JPG, PNG, or WebP file.',
            'image.max' => 'Image size must not exceed 3MB.',
        ];
    }
}
