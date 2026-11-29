<?php

namespace App\Http\Requests\Admin;

use App\Models\Blog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBlogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('slug') && is_string($this->input('slug'))) {
            $trimmed = trim($this->input('slug'));
            $this->merge([
                'slug' => $trimmed === '' ? null : mb_strtolower($trimmed, 'UTF-8'),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'title_ar'            => 'required|string|max:255',
            'title_en'            => 'nullable|string|max:255',
            'content_ar'          => 'required|string',
            'content_en'          => 'nullable|string',
            'slug'                => [
                'nullable',
                'string',
                'max:191',
                'regex:/^[\p{L}\p{N}]+(?:[-_][\p{L}\p{N}]+)*$/u',
                Rule::unique('blogs', 'slug'),
            ],
            'seo_title'           => 'nullable|string|max:255',
            'meta_description'    => 'nullable|string|max:160',
            'author_name'         => 'nullable|string|max:255',
            'status'              => ['nullable', 'string', Rule::in([Blog::STATUS_DRAFT, Blog::STATUS_PUBLISHED])],
            'featured_image'      => 'nullable|image|max:2048',
            'og_image'            => $this->hasFile('og_image') ? 'nullable|image|max:2048' : 'nullable|string|max:500',
            'blog_category_ids'   => 'nullable|array',
            'blog_category_ids.*' => 'exists:blog_categories,id',
            'published_at'        => ['nullable', 'date', 'required_if:status,' . Blog::STATUS_PUBLISHED],
        ];
    }
}
