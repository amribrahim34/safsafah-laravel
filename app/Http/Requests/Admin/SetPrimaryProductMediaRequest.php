<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use App\Models\ProductMedia;
use Illuminate\Foundation\Http\FormRequest;

class SetPrimaryProductMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $product = Product::query()->find($this->route('product'));
            if (! $product) {
                return;
            }

            $media = $product->media()->find($this->route('media'));
            if (! $media) {
                return;
            }

            if ($media->type !== ProductMedia::TYPE_IMAGE) {
                $validator->errors()->add('media', __('messages.product_media_primary_image_only'));
            }
        });
    }
}
