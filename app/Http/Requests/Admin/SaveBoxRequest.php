<?php

namespace App\Http\Requests\Admin;

use App\Models\Box;
use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PUT, or POST with _method=PUT when an image is sent) of a gift box. */
class SaveBoxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('box');
        $required = $id ? 'sometimes|required' : 'required';

        return [
            'name_ar' => "$required|string|max:255",
            'name_en' => "$required|string|max:255",
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('boxes', 'slug')->ignore($id)],
            'description_ar' => 'nullable|string|max:2000',
            'description_en' => 'nullable|string|max:2000',
            'brand_id' => "$required|integer|exists:brands,id",
            'skin_type_id' => 'nullable|integer|exists:skin_types,id',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'remove_image' => 'sometimes|boolean',
            'packaging_price' => 'nullable|numeric|min:0|max:100000',
            'is_active' => 'sometimes|boolean',
            // How the box appears on the gift pages.
            'gift_name' => 'sometimes|nullable|string|max:60',
            'card_color' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'gift_group' => 'sometimes|nullable|in:budget',
            'display_steps' => 'sometimes|nullable|array|max:8',
            'display_steps.*.label' => 'required|string|max:60',
            'display_steps.*.image' => ['required', new \App\Rules\GiftPicture],
            'display_steps.*.height' => 'required|integer|min:40|max:146',
            'items' => ($id ? 'sometimes|required' : 'required').'|array|min:1|max:12',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.quantity' => 'sometimes|integer|min:1|max:20',
        ];
    }

    /** One box is one brand. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $box = $this->route('box') ? Box::with('items')->find($this->route('box')) : null;
            $brandId = (int) ($this->input('brand_id') ?? $box?->brand_id);
            $ids = $this->has('items')
                ? array_column($this->input('items'), 'product_id')
                : ($box?->items->pluck('product_id')->filter()->all() ?? []);

            if (Product::query()->whereIn('id', $ids)->where(fn ($q) => $q->whereNull('brand_id')->orWhere('brand_id', '!=', $brandId))->exists()) {
                $validator->errors()->add('items', 'كل منتجات البوكس لازم تكون من نفس البراند.');
            }
        });
    }
}
