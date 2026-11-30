<?php

namespace App\Http\Requests\Admin;

use App\Rules\ValidProductMediaFile;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxBatch = (int) config('products.media.max_files_per_request', 10);

        return [
            'files' => ['required', 'array', 'min:1', "max:{$maxBatch}"],
            'files.*' => ['required', 'file', new ValidProductMediaFile(allowVideo: true)],
            'alt_ar' => ['nullable', 'array'],
            'alt_ar.*' => ['nullable', 'string', 'max:255'],
            'alt_en' => ['nullable', 'array'],
            'alt_en.*' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        $maxBatch = (int) config('products.media.max_files_per_request', 10);

        return [
            'files.required' => __('messages.product_media_files_required'),
            'files.array' => __('messages.product_media_files_array'),
            'files.min' => __('messages.product_media_files_min'),
            'files.max' => __('messages.product_media_files_max_batch', ['max' => $maxBatch]),
            'files.*.required' => __('messages.product_media_invalid_file'),
            'files.*.file' => __('messages.product_media_invalid_file'),
            'alt_ar.*.string' => __('messages.product_media_alt_string'),
            'alt_ar.*.max' => __('messages.product_media_alt_max'),
            'alt_en.*.string' => __('messages.product_media_alt_string'),
            'alt_en.*.max' => __('messages.product_media_alt_max'),
        ];
    }
}
