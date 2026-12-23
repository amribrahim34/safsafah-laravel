<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesProductFaqs;
use App\Rules\ValidGtin;
use App\Rules\ValidProductMediaFile;
use App\Rules\ValidProductVideoUrl;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    use ValidatesProductFaqs;

    private const CLEARABLE_LISTS = [
        'active_ingredients',
        'skin_types',
        'skin_concerns',
        'faqs_ar',
        'faqs_en',
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize empty or marker-only list fields to [] so they are cleared,
     * while omitted fields remain absent and leave existing values untouched.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (self::CLEARABLE_LISTS as $field) {
            $marker = "{$field}_present";

            if ($this->exists($field)) {
                $value = $this->input($field);
                if ($value === null || $value === '') {
                    $normalized[$field] = [];
                }
            } elseif ($this->exists($marker)) {
                $normalized[$field] = [];
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name_ar' => 'required|string|max:255',
            'name_en' => 'required|string|max:255',
            'description_ar' => 'nullable|string',
            'description_en' => 'nullable|string',
            'price' => 'required|numeric',
            'sku' => 'nullable|string|max:255|unique:products,sku,' . $this->route('product'),
            'gtin' => ['nullable', 'string', new ValidGtin()],
            'is_available' => 'sometimes|boolean',
            'category_ids'   => 'required|array|min:1',
            'category_ids.*' => 'exists:categories,id',
            'brand_id' => 'required|exists:brands,id',
            // Rebuild the URL from the current names. Omitted = the URL stays as it is.
            'regenerate_slug' => 'sometimes|boolean',
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', new ValidProductMediaFile(allowVideo: false)],
            'video_url' => ['nullable', 'string', 'max:2000', 'url:http,https', new ValidProductVideoUrl()],
            'active_ingredients' => 'nullable|array',
            'active_ingredients.*' => 'exists:active_ingredients,id',
            'product_type' => 'sometimes|string|in:skin,hair,body',
            'skin_types' => 'nullable|array',
            'skin_types.*' => 'exists:skin_types,id',
            'skin_concerns' => 'nullable|array',
            'skin_concerns.*' => 'exists:skin_concerns,id',
            'discount' => 'nullable|numeric|min:0',
            'discount_starts_at' => 'nullable|date|required_with:discount',
            'discount_ends_at' => 'nullable|date|after:discount_starts_at|required_with:discount',
            ...$this->faqRules(),
            'seo_name_ar' => 'nullable|string|max:150',
            'seo_name_en' => 'nullable|string|max:150',
            'meta_description_ar' => 'nullable|string|max:300',
            'refill_days' => 'nullable|integer|min:1|max:730',
        ];
    }

    public function messages(): array
    {
        return [
            'image.file' => __('messages.product_media_invalid_file'),
            'image.mimes' => __('messages.product_media_invalid_image_type'),
            'image.max' => __('messages.product_media_image_max_size'),
        ];
    }
}
