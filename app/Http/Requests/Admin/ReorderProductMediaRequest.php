<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class ReorderProductMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'integer'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $product = Product::query()->find($this->route('product'));
            if (! $product) {
                return;
            }

            $providedIds = array_map('intval', $this->input('ids', []));
            $existingIds = $product->media()->pluck('id')->map(static fn ($id): int => (int) $id)->all();

            $hasDuplicates = count($providedIds) !== count(array_unique($providedIds));
            sort($providedIds);
            sort($existingIds);

            if ($hasDuplicates || $providedIds !== $existingIds) {
                $validator->errors()->add('ids', __('messages.product_media_order_ids_exact'));
            }
        });
    }

    public function messages(): array
    {
        return [
            'ids.required' => __('messages.product_media_order_ids_required'),
            'ids.array' => __('messages.product_media_order_ids_array'),
            'ids.*.integer' => __('messages.product_media_order_ids_exact'),
        ];
    }
}
